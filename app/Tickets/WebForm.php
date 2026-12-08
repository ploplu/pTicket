<?php

namespace App\Tickets;

use App\Enums\TicketState;
use App\Enums\UserClassification;
use App\Enums\UserType;
use App\Events\TicketCreated;
use App\Mail\RuleMail;
use App\Mail\WebRequestConfirmation;
use App\Models\NotificationTemplate;
use App\Models\Queue;
use App\Models\Ticket;
use App\Models\TicketStatus;
use App\Models\User;
use App\Models\WebRequest;
use App\Support\MailTemplates;
use App\Support\Placeholders;
use App\Support\Settings;
use App\Support\TicketNumbers;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * The public portal: the start page for visitors with its request form.
 *
 * The visitor picks a topic, one of the queues enabled for the portal; it
 * decides where the ticket goes and starts its subject.
 *
 * Anyone can type any address into a public form, so by default a request
 * only becomes a ticket once the sender clicks the link mailed to that
 * address (setting webform_confirm). Without confirmation the ticket is
 * created at once, but the sender gets no portal access: they never proved
 * the address is theirs.
 */
class WebForm
{
    public const CONFIRM_HOURS = 24;

    /** Setting: id of the notification template for the confirmation mail (empty: the built-in, translated mail). */
    public const CONFIRM_TEMPLATE = 'webform_confirm_template';

    public function __construct(
        private readonly Settings $settings,
        private readonly TicketNumbers $numbers,
        private readonly Placeholders $placeholders,
    ) {}

    /**
     * Whether visitors get the start page at all; off sends them to sign in.
     */
    public function portalEnabled(): bool
    {
        return (bool) $this->settings->get('public_portal', true);
    }

    /**
     * Whether the request form can be offered: portal on and at least one topic.
     */
    public function enabled(): bool
    {
        return $this->portalEnabled() && $this->topics()->isNotEmpty();
    }

    public function confirmationRequired(): bool
    {
        return (bool) $this->settings->get('webform_confirm', true);
    }

    /**
     * The queues visitors can choose from.
     *
     * @return Collection<int, Queue>
     */
    public function topics(): Collection
    {
        return Queue::forPortal();
    }

    /**
     * Ticket subject: the topic (as staff know it) and the start of the message.
     */
    public static function subject(Queue $queue, string $body): string
    {
        $firstLine = Str::limit(trim((string) strtok(trim($body), "\n")), 80, '…');

        return Str::limit($firstLine !== '' ? $queue->name.' – '.$firstLine : $queue->name, 250, '');
    }

    /**
     * Stores the request and mails the confirmation link (in the visitor's language).
     *
     * @param  array{name: string, email: string, queue_id: int, body: string}  $data
     */
    public function requestConfirmation(array $data, ?string $ip): WebRequest
    {
        $token = Str::random(48);
        $queue = Queue::findOrFail($data['queue_id']);

        $request = WebRequest::create($data + [
            'subject' => self::subject($queue, $data['body']),
            'locale' => app()->getLocale(),
            'token_hash' => hash('sha256', $token),
            'ip' => $ip,
            'expires_at' => now()->addHours(self::CONFIRM_HOURS),
        ]);

        try {
            Mail::to($data['email'])->locale(app()->getLocale())
                ->sendNow($this->confirmationMail($request, $queue->portalName(), route('request.confirm', $token)));
        } catch (\Throwable $e) {
            $request->delete();

            throw $e;
        }

        return $request;
    }

    /**
     * The chosen notification template, if it still has the confirmation link.
     */
    public function confirmationTemplate(): ?NotificationTemplate
    {
        return app(MailTemplates::class)->get(self::CONFIRM_TEMPLATE);
    }

    /**
     * The confirmation mail: the chosen template, or else the built-in mail in the visitor's language.
     */
    private function confirmationMail(WebRequest $request, string $topic, string $url): Mailable
    {
        if (! $template = $this->confirmationTemplate()) {
            return new WebRequestConfirmation($request, $topic, $url);
        }

        $values = [
            'request.name' => (string) $request->name,
            'request.email' => (string) $request->email,
            'request.topic' => $topic,
            'request.text' => (string) $request->body,
            'request.link' => $url,
            'request.hours' => (string) self::CONFIRM_HOURS,
        ];

        return new RuleMail(
            $this->placeholders->render($template->subject, extra: $values),
            $this->placeholders->render($template->body, extra: $values),
        );
    }

    /**
     * The pending request for a link token, if it is still valid.
     */
    public function pending(string $token): ?WebRequest
    {
        return WebRequest::where('token_hash', hash('sha256', $token))->where('expires_at', '>', now())->first();
    }

    /**
     * Turns a confirmed request into a ticket; the link cannot be used twice.
     */
    public function confirm(WebRequest $request): ?Ticket
    {
        return DB::transaction(function () use ($request) {
            $ticket = $this->createTicket([
                'name' => $request->name,
                'email' => $request->email,
                'queue_id' => (int) $request->queue_id,
                'body' => $request->body,
            ], $request->locale);
            $request->delete();

            return $ticket;
        });
    }

    /**
     * Creates the ticket, or returns null for senders classified as spam
     * (dropped quietly, like spam mail would be). A topic that was removed
     * from the portal meanwhile falls back to the first one still offered.
     *
     * @param  array{name: string, email: string, queue_id: int, body: string}  $data
     */
    public function createTicket(array $data, ?string $locale = null): ?Ticket
    {
        $email = mb_strtolower(trim($data['email']));
        $customer = User::where('email', $email)->first()
            ?? User::create(['email' => $email, 'name' => $data['name'], 'type' => UserType::Customer, 'locale' => $locale ?? app()->getLocale()]);

        if ($customer->classification === UserClassification::Spam) {
            return null;
        }

        $queue = Queue::find($data['queue_id']) ?? $this->topics()->first() ?? Queue::tree()->first();
        $subject = self::subject($queue, $data['body']);

        [$ticket, $article] = DB::transaction(function () use ($customer, $data, $queue, $subject) {
            $ticket = Ticket::create([
                ...$this->numbers->assign(),
                'subject' => $subject,
                'queue_id' => $queue->id,
                'status_id' => TicketStatus::forState(TicketState::New)->id,
                'customer_id' => $customer->id,
                'priority' => 3,
                'source' => 'web',
                'last_activity_at' => now(),
            ]);

            $article = $ticket->articles()->create([
                'type' => 'inbound',
                'author_id' => $customer->id,
                'from' => $data['name'].' <'.$customer->email.'>',
                'subject' => $subject,
                'is_html' => false,
                'body_text' => $data['body'],
            ]);

            return [$ticket, $article];
        });

        // Alerts and event rules, exactly as for a ticket that arrived by mail.
        TicketCreated::dispatch($ticket, $article);

        return $ticket;
    }

    /**
     * Removes expired, never-confirmed requests (scheduled daily).
     */
    public function prune(): int
    {
        return WebRequest::where('expires_at', '<=', now())->delete();
    }
}
