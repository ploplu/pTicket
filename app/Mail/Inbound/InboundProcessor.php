<?php

namespace App\Mail\Inbound;

use App\Enums\TicketState;
use App\Enums\UserType;
use App\Events\MailReceived;
use App\Events\TicketCreated;
use App\Models\MailAccount;
use App\Models\MailAlias;
use App\Models\Ticket;
use App\Models\TicketArticle;
use App\Models\TicketStatus;
use App\Models\User;
use App\Support\MailHtml;
use App\Support\TicketNumbers;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Stores an inbound message: as a reply on the ticket it belongs to, or as a
 * new ticket routed by the pre-filter. Fires MailReceived / TicketCreated.
 */
class InboundProcessor
{
    public const CREATED = 'created';
    public const APPENDED = 'appended';
    public const TRASHED = 'trashed';
    public const DUPLICATE = 'duplicate';
    public const IGNORED = 'ignored';

    public function __construct(
        private readonly Prefilter $prefilter,
        private readonly TicketNumbers $numbers,
    ) {}

    /** The ticket the last process()/import() call stored the mail on (null when ignored or a duplicate). */
    public ?Ticket $lastTicket = null;

    public function process(MailAccount $account, InboundMessage $message): string
    {
        return $this->run($account, $message, null);
    }

    /**
     * A mail an agent hands over by hand (e.g. from the Thunderbird add-on):
     * the pre-filter never trashes it, it goes to $queueId (or onto $target),
     * and subject/thread matching is skipped when a target is given.
     */
    public function import(MailAccount $account, InboundMessage $message, ?int $queueId, ?Ticket $target = null): string
    {
        return $this->run($account, $message, ['queue_id' => $queueId, 'target' => $target]);
    }

    /**
     * @param  array{queue_id: ?int, target: ?Ticket}|null  $manual
     */
    private function run(MailAccount $account, InboundMessage $message, ?array $manual): string
    {
        $this->lastTicket = null;

        if (! filter_var($message->fromEmail, FILTER_VALIDATE_EMAIL)) {
            Log::info('Inbound mail ignored: no valid sender.', ['account' => $account->id, 'message_id' => $message->messageId]);

            return self::IGNORED;
        }

        if ($this->isOwnAddress($message->fromEmail)) {
            // Mail sent by one of our own mailboxes: processing it could start a mail loop.
            Log::info('Inbound mail ignored: sent from a system address.', ['from' => $message->fromEmail]);

            return self::IGNORED;
        }

        if ($message->messageId && TicketArticle::where('message_id', $message->messageId)->exists()) {
            return self::DUPLICATE;
        }

        [$result, $ticket, $article, $decision] = DB::transaction(fn () => $this->store($account, $message, $manual));
        $this->lastTicket = $ticket;

        $autoSubmitted = $message->isAutoSubmitted();

        MailReceived::dispatch($ticket, $article, $decision, $result !== self::APPENDED, $autoSubmitted);

        if ($result === self::CREATED) {
            TicketCreated::dispatch($ticket, $article, $autoSubmitted);
        }

        return $result;
    }

    /**
     * @return array{0: string, 1: Ticket, 2: TicketArticle, 3: PrefilterDecision}
     */
    private function store(MailAccount $account, InboundMessage $message, ?array $manual = null): array
    {
        $sender = User::where('email', $message->fromEmail)->first();
        $decision = $this->prefilter->decide($account, $message, $sender);

        if ($manual !== null) {
            // An agent chose this mail on purpose: keep classification and tags, never trash it.
            $decision = new PrefilterDecision(
                $manual['queue_id'] ?? $decision->queueId,
                false,
                $decision->classification,
                $decision->matchedRules,
                'manual',
                $decision->classifiedByRule,
                $decision->tags,
            );
        }

        $sender = $this->resolveSender($sender, $message, $decision);

        $ticket = $manual['target'] ?? null;
        $ticket ??= $decision->trash ? null : $this->findThread($message);

        if ($ticket) {
            $article = $this->storeArticle($ticket, $message);
            $this->reopenIfNeeded($ticket);
            $ticket->forceFill(['last_activity_at' => now()])->save();
            // Before the events fire, so event rules can already test for these tags.
            $ticket->changeTags($decision->tags);

            return [self::APPENDED, $ticket, $article, $decision];
        }

        $ticket = $this->createTicket($account, $message, $decision, $sender);
        $article = $this->storeArticle($ticket, $message);
        $ticket->changeTags($decision->tags);

        return [$decision->trash ? self::TRASHED : self::CREATED, $ticket, $article, $decision];
    }

    private function resolveSender(?User $sender, InboundMessage $message, PrefilterDecision $decision): User
    {
        if (! $sender) {
            $sender = new User([
                'name' => Str::limit($message->fromName !== '' ? $message->fromName : Str::before($message->fromEmail, '@'), 250, ''),
                'email' => $message->fromEmail,
                'type' => UserType::Customer,
                'classification' => $decision->classification,
            ]);
            $sender->password = null;
            $sender->save();

            return $sender;
        }

        // Repairs names stored while they were still MIME-encoded ("=?utf-8?B?...?=").
        if (str_contains((string) $sender->name, '=?') && $message->fromName !== '' && ! str_contains($message->fromName, '=?')) {
            $sender->forceFill(['name' => Str::limit($message->fromName, 250, '')])->save();
        }

        // Classification rules keep the user list up to date; heuristics never overwrite a known sender.
        if ($decision->classifiedByRule && ! $sender->isStaff() && $sender->classification !== $decision->classification) {
            $sender->forceFill(['classification' => $decision->classification])->save();
        }

        return $sender;
    }

    private function findThread(InboundMessage $message): ?Ticket
    {
        $ticket = null;

        if ($number = $this->numbers->fromSubject($message->subject)) {
            $ticket = Ticket::findByNumber($number);
        }

        if (! $ticket && $ids = $message->threadIds()) {
            $ticketId = TicketArticle::whereIn('message_id', $ids)->latest('id')->value('ticket_id');
            $ticket = $ticketId ? Ticket::find($ticketId) : null;
        }

        // Deleted tickets are final: a reply starts a new ticket.
        return $ticket && $ticket->state() !== TicketState::Deleted ? $ticket : null;
    }

    private function reopenIfNeeded(Ticket $ticket): void
    {
        if (in_array($ticket->state(), [TicketState::Closed, TicketState::Paused], true)) {
            $ticket->transitionTo(TicketStatus::forState(TicketState::Open));
        }
    }

    private function createTicket(MailAccount $account, InboundMessage $message, PrefilterDecision $decision, User $sender): Ticket
    {
        $status = TicketStatus::forState($decision->trash ? TicketState::Deleted : TicketState::New);

        for ($attempt = 1; ; $attempt++) {
            try {
                // Savepoint, so a number collision does not abort the outer transaction.
                return DB::transaction(fn () => Ticket::create([
                    ...$this->numbers->assign(),
                    'subject' => Str::limit($message->subject !== '' ? $message->subject : __('tickets.no_subject'), 250, ''),
                    'queue_id' => $decision->trash ? null : $decision->queueId,
                    'status_id' => $status->id,
                    'customer_id' => $sender->id,
                    'mail_account_id' => $account->id,
                    'source' => 'email',
                    'last_activity_at' => now(),
                ]));
            } catch (UniqueConstraintViolationException $e) {
                if ($attempt >= 5) {
                    throw $e;
                }
            }
        }
    }

    private function storeArticle(Ticket $ticket, InboundMessage $message): TicketArticle
    {
        $html = $message->html !== '' ? MailHtml::sanitize($message->html) : '';

        $article = $ticket->articles()->create([
            'type' => 'inbound',
            'from' => $this->formatAddress($message->fromEmail, $message->fromName),
            'to' => implode(', ', array_map(fn ($a) => $this->formatAddress($a['email'], $a['name']), $message->to)),
            'cc' => implode(', ', array_map(fn ($a) => $this->formatAddress($a['email'], $a['name']), $message->cc)) ?: null,
            'subject' => Str::limit($message->subject, 250, ''),
            'is_html' => $html !== '',
            'body_html' => $html !== '' ? $html : null,
            'body_text' => $message->text !== '' ? $message->text : (MailHtml::toText($html) ?: null),
            'message_id' => $message->messageId,
            'in_reply_to' => $message->inReplyTo,
            'headers' => $message->headers,
        ]);

        $this->storeAttachments($ticket, $article, $message);

        return $article;
    }

    private function storeAttachments(Ticket $ticket, TicketArticle $article, InboundMessage $message): void
    {
        $maxBytes = config('ticket.mail.max_attachment_mb') * 1024 * 1024;

        foreach ($message->attachments as $attachment) {
            if ($attachment->size() > $maxBytes) {
                Log::warning('Inbound attachment skipped: too large.', [
                    'ticket' => $ticket->number, 'filename' => $attachment->filename, 'bytes' => $attachment->size(),
                ]);

                continue;
            }

            $path = "attachments/{$ticket->id}/{$article->id}/".Str::uuid();
            Storage::disk('local')->put($path, $attachment->content);

            $article->attachments()->create([
                'filename' => self::safeFilename($attachment->filename),
                'mime' => Str::limit($attachment->mime, 250, ''),
                'size' => $attachment->size(),
                'path' => $path,
                'content_id' => $attachment->contentId,
            ]);
        }
    }

    public static function safeFilename(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = preg_replace('/[\x00-\x1F\x7F]+/u', '', $name);

        return Str::limit(trim($name, ' .') ?: 'attachment', 200, '');
    }

    private function formatAddress(string $email, string $name): string
    {
        return $name !== '' ? '"'.str_replace('"', '', $name).'" <'.$email.'>' : $email;
    }

    private function isOwnAddress(string $email): bool
    {
        return MailAccount::where('email', $email)->exists() || MailAlias::where('address', $email)->exists();
    }
}
