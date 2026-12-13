<?php

namespace App\Tickets;

use App\Enums\TicketState;
use App\Enums\UserType;
use App\Events\TicketCreated;
use App\Events\TicketUpdated;
use App\Jobs\SendArticleMail;
use App\Mail\Inbound\InboundProcessor;
use App\Mail\Outbound\OutboundMailer;
use App\Models\Attachment;
use App\Models\CustomField;
use App\Models\NotificationTemplate;
use App\Models\Queue;
use App\Models\Signature;
use App\Models\Sla;
use App\Models\Tag;
use App\Models\Ticket;
use App\Models\TicketArticle;
use App\Models\TicketStatus;
use App\Models\TicketType;
use App\Models\User;
use App\Support\MailHtml;
use App\Support\Placeholders;
use App\Support\TicketNumbers;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Everything staff do to tickets: property changes, replies, notes,
 * forwards and manually created tickets. Callers authorise first.
 */
class TicketService
{
    public function __construct(
        private readonly TicketNumbers $numbers,
        private readonly Placeholders $placeholders,
        private readonly OutboundMailer $mailer,
        private readonly AgentNotifier $notifier,
    ) {}

    /**
     * Applies several property changes at once. Keys are optional:
     * status_id, owner_id (null = unassign), queue_id, priority, fields[id => value],
     * tags (replaces all), add_tags / remove_tags (names; for bulk changes).
     *
     * @param  array<string, mixed>  $changes
     *
     * @throws ValidationException when a change is not allowed
     */
    public function update(Ticket $ticket, array $changes, User $by): void
    {
        $ticket->changedProperties = [];
        $this->apply($ticket, $changes, $by);
        $changed = array_values(array_unique($ticket->changedProperties));
        $ticket->changedProperties = [];

        // Event rules for "ticket changed" / "moved to the trash".
        if ($changed) {
            TicketUpdated::dispatch($ticket, $changed, $by);
        }
    }

    /**
     * The changes of update(), without raising the event (used while creating a ticket).
     *
     * @param  array<string, mixed>  $changes
     */
    private function apply(Ticket $ticket, array $changes, User $by): void
    {
        $ticket->loadMissing(['status', 'queue', 'owner']);

        DB::transaction(function () use ($ticket, $changes, $by) {
            if (array_key_exists('queue_id', $changes) && (int) $changes['queue_id'] !== (int) $ticket->queue_id) {
                $queueId = (int) $changes['queue_id'];

                if (! $by->canAccessQueue($queueId)) {
                    throw ValidationException::withMessages(['queue_id' => __('tickets.queue_not_allowed')]);
                }

                $old = $ticket->queue?->name;
                $ticket->queue()->associate(Queue::findOrFail($queueId));
                $ticket->save();
                $ticket->startHistory();
                $ticket->recordHistory('queue_changed', 'queue', $old, $ticket->queue->name, $by);
            }

            if (array_key_exists('owner_id', $changes) && $changes['owner_id'] != $ticket->owner_id) {
                $owner = $changes['owner_id'] ? User::find($changes['owner_id']) : null;

                if ($owner && (! $owner->isStaff() || ! $owner->is_active || ! $owner->canAccessQueue($ticket->queue_id))) {
                    throw ValidationException::withMessages(['owner_id' => __('tickets.owner_not_allowed')]);
                }

                $old = $ticket->owner?->name;
                $ticket->owner()->associate($owner);
                $ticket->save();
                $ticket->startHistory();
                $ticket->recordHistory('owner_changed', 'owner', $old, $owner?->name, $by);
                if ($owner) {
                    $this->notifier->assigned($ticket, $owner, $by);
                }
            }

            if (array_key_exists('type_id', $changes) && (int) $changes['type_id'] !== (int) $ticket->type_id) {
                $type = TicketType::findOrFail((int) $changes['type_id']);
                $old = $ticket->type?->name;
                $ticket->type()->associate($type)->save();
                $ticket->startHistory();
                $ticket->recordHistory('type_changed', 'type', $old, $type->name, $by);
            }

            // "queue" = follow the queue's SLA, "none" = no SLA, else an SLA id (both chosen by hand).
            if (array_key_exists('sla', $changes) && $changes['sla'] !== null) {
                $manual = $changes['sla'] !== 'queue';
                $slaId = match ($changes['sla']) {
                    'queue' => $ticket->queue?->sla_id,
                    'none' => null,
                    default => Sla::whereKey((int) $changes['sla'])->value('id') ?? throw ValidationException::withMessages(['sla' => __('validation.exists', ['attribute' => 'SLA'])]),
                };

                if ($slaId !== $ticket->sla_id || $manual !== $ticket->sla_manual) {
                    $old = $ticket->sla?->name;
                    $ticket->forceFill(['sla_id' => $slaId, 'sla_manual' => $manual])->save();
                    $ticket->unsetRelation('sla');
                    if ($old !== $ticket->sla?->name) {
                        $ticket->startHistory();
                        $ticket->recordHistory('sla_changed', 'sla', $old, $ticket->sla?->name, $by);
                    }
                }
            }

            if (array_key_exists('priority', $changes) && (int) $changes['priority'] !== $ticket->priority) {
                $old = $ticket->priority;
                $ticket->priority = max(1, min(5, (int) $changes['priority']));
                $ticket->save();
                $ticket->recordHistory('priority_changed', 'priority', $old, $ticket->priority, $by);
            }

            if (! empty($changes['fields']) && is_array($changes['fields'])) {
                $this->updateFields($ticket, $changes['fields'], $by);
            }

            if (array_key_exists('tags', $changes) || ! empty($changes['add_tags']) || ! empty($changes['remove_tags'])) {
                $this->updateTags($ticket, $changes, $by);
            }

            // The pending date, typed in the display timezone; it only applies to paused statuses.
            if (filled($changes['pending_until'] ?? null)) {
                $until = \Carbon\CarbonImmutable::parse((string) $changes['pending_until'], \App\Support\LocalTime::tz())->utc();
                if ($until->isPast()) {
                    throw ValidationException::withMessages(['pending_until' => __('tickets.pending.past')]);
                }
                $target = ! empty($changes['status_id']) ? TicketStatus::find($changes['status_id']) : $ticket->status;
                if ($target?->state === TicketState::Paused && ! ($ticket->pending_until && $until->equalTo($ticket->pending_until))) {
                    $old = $ticket->pending_until ? \App\Support\LocalTime::format($ticket->pending_until) : null;
                    $ticket->forceFill(['pending_until' => $until])->save();
                    if ($ticket->state() === TicketState::Paused) {
                        $ticket->recordHistory('pending_changed', 'pending_until', $old, \App\Support\LocalTime::format($until), $by);
                    }
                }
            }

            // Status last, so a ticket can be moved and closed in one go.
            if (! empty($changes['status_id']) && (int) $changes['status_id'] !== $ticket->status_id) {
                $status = TicketStatus::findOrFail($changes['status_id']);

                if (! $status->active) {
                    throw ValidationException::withMessages(['status_id' => __('tickets.status_inactive', ['name' => $status->name])]);
                }

                if ($status->state === TicketState::Deleted && ! $by->hasPermission('ticket:delete')) {
                    throw ValidationException::withMessages(['status_id' => __('tickets.delete_not_allowed')]);
                }

                if (! $ticket->transitionTo($status, $by)) {
                    throw ValidationException::withMessages(['status_id' => __('tickets.transition_not_allowed')]);
                }
            }

            $ticket->forceFill(['last_activity_at' => now()])->save();
        });
    }

    /**
     * `tags` replaces the whole list (null or [] removes all); `add_tags` and
     * `remove_tags` change only those names. Unknown names become new tags.
     *
     * @param  array<string, mixed>  $changes
     */
    private function updateTags(Ticket $ticket, array $changes, User $by): void
    {
        $ticket->changeTags(
            Tag::parse($changes['add_tags'] ?? []),
            Tag::parse($changes['remove_tags'] ?? []),
            array_key_exists('tags', $changes) ? Tag::parse($changes['tags']) : null,
            $by,
        );
    }

    /**
     * @param  array<int|string, mixed>  $values  custom field id => value
     */
    private function updateFields(Ticket $ticket, array $values, User $by): void
    {
        $fields = CustomField::forQueue($ticket->queue_id)->keyBy('id');

        foreach ($values as $fieldId => $value) {
            $field = $fields->get((int) $fieldId);

            if (! $field) {
                continue; // not applicable to this ticket's queue
            }

            $validator = validator(['value' => $value], ['value' => $field->rules()]);

            if ($validator->fails()) {
                throw ValidationException::withMessages(["fields.{$field->id}" => "{$field->label}: ".$validator->errors()->first('value')]);
            }

            $value = $field->type === 'checkbox' ? ($value ? '1' : '0') : ($value === null ? null : (string) $value);
            $existing = $ticket->fieldValues()->where('custom_field_id', $field->id)->first();

            if ($existing?->value === $value || (! $existing && ($value === null || $value === ''))) {
                continue;
            }

            $ticket->fieldValues()->updateOrCreate(['custom_field_id' => $field->id], ['value' => $value]);
            $ticket->recordHistory('field_changed', $field->label, $existing?->value, $value, $by);
        }
    }

    /**
     * Sends an answer. $data: to, cc, bcc (address lists), subject, format (html|text),
     * body, quote (bool), status_id (optional status after sending), attachments.
     *
     * @param  array<string, mixed>  $data
     */
    public function reply(Ticket $ticket, array $data, User $by): TicketArticle
    {
        $this->ensureCanSendMail($ticket);

        $article = DB::transaction(function () use ($ticket, $data, $by) {
            $last = $ticket->articles()->whereIn('type', ['inbound', 'outbound'])->latest('id')->first();
            [$html, $text] = $this->composeBody($ticket, $data, $by, quote: ! empty($data['quote']) ? $last : null);

            $article = $this->createOutbound($ticket, $by, [
                'to' => $data['to'],
                'cc' => $data['cc'] ?? null,
                'bcc' => $data['bcc'] ?? null,
                'subject' => $this->subjectWithTag($ticket, $data['subject'] ?? null, 'RE'),
                'is_html' => $html !== null,
                'body_html' => $html,
                'body_text' => $text,
                'in_reply_to' => $ticket->articles()->where('type', 'inbound')->latest('id')->value('message_id'),
            ], $data['attachments'] ?? []);

            $this->afterAnswer($ticket, $by);
            $ticket->recordHistory('replied', null, null, implode(', ', TicketArticle::splitAddresses($data['to'])), $by);

            if (! empty($data['status_id'])) {
                $this->update($ticket, ['status_id' => $data['status_id']], $by);
            }

            return $article;
        });

        SendArticleMail::dispatch($article);

        return $article;
    }

    /**
     * Forwards one article (default: the latest mail) with its attachments.
     *
     * @param  array<string, mixed>  $data  to, cc, body (comment), format, article_id
     */
    public function forward(Ticket $ticket, array $data, User $by): TicketArticle
    {
        $this->ensureCanSendMail($ticket);

        $original = $ticket->articles()->whereKey($data['article_id'] ?? 0)->first()
            ?? $ticket->articles()->whereIn('type', ['inbound', 'outbound'])->latest('id')->firstOrFail();

        $article = DB::transaction(function () use ($ticket, $data, $by, $original) {
            [$html, $text] = $this->composeBody($ticket, $data + ['body' => ''], $by, forward: $original);

            $article = $this->createOutbound($ticket, $by, [
                'to' => $data['to'],
                'cc' => $data['cc'] ?? null,
                'subject' => $this->subjectWithTag($ticket, $data['subject'] ?? 'FW: '.($original->subject ?: $ticket->subject), 'FW'),
                'is_html' => $html !== null,
                'body_html' => $html,
                'body_text' => $text,
            ], $data['attachments'] ?? []);

            foreach ($original->attachments as $attachment) {
                $this->copyAttachment($attachment, $ticket, $article);
            }

            $ticket->recordHistory('forwarded', null, null, implode(', ', TicketArticle::splitAddresses($data['to'])), $by);
            $ticket->forceFill(['last_activity_at' => now()])->save();

            return $article;
        });

        SendArticleMail::dispatch($article);

        return $article;
    }

    /**
     * Sends the queue's automatic answer to the customer of a new ticket. It goes
     * out like an answer (sending account, ticket number in the subject, threaded,
     * portal link, account footer) but leaves the ticket untouched: still new,
     * unassigned and without a first response. Callers check whether to send.
     */
    public function autoReply(Ticket $ticket, NotificationTemplate $template, ?TicketArticle $inbound): ?TicketArticle
    {
        $ticket->loadMissing(['queue', 'customer', 'status', 'owner']);
        $email = $ticket->customer?->email;

        if (! $email || ! $this->canSendMail($ticket)) {
            return null;
        }

        $text = $this->placeholders->render($template->body, $ticket, $inbound);
        if ($footer = $this->mailer->accountFor($ticket)?->footer) {
            $text .= "\n\n".$this->placeholders->render($footer, $ticket, $inbound);
        }

        $article = $this->createOutbound($ticket, null, [
            'auto_reply' => true,
            'to' => $email,
            'subject' => $this->subjectWithTag($ticket, $this->placeholders->render($template->subject, $ticket, $inbound), 'RE'),
            'is_html' => false,
            'body_text' => trim(str_replace("\r\n", "\n", $text)),
            'in_reply_to' => $inbound?->message_id,
        ], []);

        SendArticleMail::dispatch($article);

        return $article;
    }

    /**
     * Mail can only go out through a mail account: the queue's sending account
     * or the account the ticket arrived on. There is no fallback to the
     * system mailer, which is meant for alerts and sign-in codes.
     */
    public function canSendMail(Ticket $ticket): bool
    {
        return $this->mailer->accountFor($ticket) !== null;
    }

    /**
     * @throws ValidationException
     */
    public function ensureCanSendMail(Ticket $ticket): void
    {
        if (! $this->canSendMail($ticket)) {
            throw ValidationException::withMessages(['mail' => __('tickets.no_mail_account', ['queue' => $ticket->queue?->name ?? '–'])]);
        }
    }

    /**
     * Applies a macro: its property changes, then its internal note (placeholders filled in).
     *
     * @throws ValidationException when a change is not allowed (nothing is changed then)
     */
    public function applyMacro(Ticket $ticket, \App\Models\Macro $macro, User $by): void
    {
        DB::transaction(function () use ($ticket, $macro, $by) {
            $ticket->startHistory();
            $ticket->recordHistory('macro_applied', 'macro', null, $macro->name, $by);
            $this->update($ticket, $macro->changesFor($by), $by);

            $note = trim((string) ($macro->changes['note'] ?? ''));
            if ($note !== '') {
                $this->note($ticket, ['body' => $this->placeholders->render($note, $ticket->fresh(), null, $by), 'format' => 'text'], $by);
            }
        });
    }

    /**
     * Adds an internal note; never sent to anyone.
     *
     * @param  array<string, mixed>  $data  body, format, attachments
     */
    public function note(Ticket $ticket, array $data, User $by): TicketArticle
    {
        return DB::transaction(function () use ($ticket, $data, $by) {
            [$html, $text] = $this->formatBody((string) $data['body'], $data['format'] ?? 'text');

            $article = $ticket->articles()->create([
                'type' => 'note',
                'author_id' => $by->id,
                'from' => $by->name,
                'subject' => $ticket->subject,
                'is_html' => $html !== null,
                'body_html' => $html,
                'body_text' => $text,
            ]);

            $this->storeUploads($ticket, $article, $data['attachments'] ?? []);
            $ticket->recordHistory('note_added', null, null, null, $by);
            $ticket->forceFill(['last_activity_at' => now()])->save();

            return $article;
        });
    }

    /**
     * Creates a ticket on behalf of a customer (manual entry or phone call).
     *
     * @param  array<string, mixed>  $data  customer_email, customer_name, subject, queue_id, priority,
     *                                      source (manual|phone|api), body, format, owner_id, fields
     */
    public function create(array $data, User $by): Ticket
    {
        $ticket = DB::transaction(function () use ($data, $by) {
            $customer = User::firstOrCreate(
                ['email' => strtolower(trim($data['customer_email']))],
                ['name' => ($data['customer_name'] ?? null) ?: Str::before($data['customer_email'], '@'), 'type' => UserType::Customer],
            );

            $ticket = Ticket::create([
                ...$this->numbers->assign(),
                'subject' => $data['subject'],
                'queue_id' => (int) $data['queue_id'],
                'status_id' => TicketStatus::forState(TicketState::New)->id,
                'customer_id' => $customer->id,
                'priority' => (int) ($data['priority'] ?? 3),
                'source' => $data['source'],
                'type_id' => isset($data['type_id']) ? (int) $data['type_id'] : null,
                'last_activity_at' => now(),
            ]);

            [$html, $text] = $this->formatBody((string) $data['body'], $data['format'] ?? 'text');

            // API tickets carry the customer's own message; phone/manual ones are written by the agent.
            $article = $ticket->articles()->create([
                'type' => ['phone' => 'phone', 'api' => 'inbound'][$data['source']] ?? 'note',
                'author_id' => $by->id,
                'from' => $customer->name.' <'.$customer->email.'>',
                'subject' => $data['subject'],
                'is_html' => $html !== null,
                'body_html' => $html,
                'body_text' => $text,
            ]);
            $this->storeUploads($ticket, $article, $data['attachments'] ?? []);

            $changes = array_filter([
                'owner_id' => $data['owner_id'] ?? null,
                'fields' => $data['fields'] ?? null,
            ]);

            if ($changes) {
                $this->apply($ticket, $changes, $by); // part of "created", not a change
            }

            return [$ticket, $article];
        });

        TicketCreated::dispatch($ticket[0], $ticket[1]);

        return $ticket[0];
    }

    /**
     * A reply to a new ticket opens it (and starts its audit trail); the first
     * answer is the first response and an unassigned ticket goes to the replier.
     */
    private function afterAnswer(Ticket $ticket, User $by): void
    {
        if ($ticket->state() === TicketState::New) {
            $ticket->transitionTo(TicketStatus::forState(TicketState::Open), $by);
        }

        $ticket->forceFill([
            'first_response_at' => $ticket->first_response_at ?? now(),
            'last_update_at' => now(), // the SLA update clock starts again
            'last_activity_at' => now(),
        ]);

        if (! $ticket->owner_id) {
            $ticket->owner()->associate($by);
            $ticket->recordHistory('owner_changed', 'owner', null, $by->name, $by);
        }

        $ticket->save();
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<UploadedFile>  $uploads
     */
    private function createOutbound(Ticket $ticket, ?User $by, array $attributes, array $uploads): TicketArticle
    {
        $account = $this->mailer->accountFor($ticket);
        $from = $this->mailer->fromAddress($account, $ticket);
        $domain = Str::after($from->getAddress(), '@') ?: (parse_url(config('app.url'), PHP_URL_HOST) ?: 'localhost');

        $article = $ticket->articles()->create($attributes + [
            'type' => 'outbound',
            'author_id' => $by?->id,
            'from' => $from->toString(),
            'message_id' => Str::uuid().'@'.$domain,
            'send_status' => 'queued',
        ]);

        $this->storeUploads($ticket, $article, $uploads);

        return $article;
    }

    /**
     * Body plus signature, account footer and an optional quote or forwarded message.
     *
     * @param  array<string, mixed>  $data
     * @return array{0: ?string, 1: string} [html or null, text]
     */
    private function composeBody(Ticket $ticket, array $data, User $by, ?TicketArticle $quote = null, ?TicketArticle $forward = null): array
    {
        $ticket->loadMissing(['queue.signature', 'customer', 'status']);
        $isHtml = ($data['format'] ?? 'text') === 'html';

        [$html, $text] = $this->formatBody((string) ($data['body'] ?? ''), $isHtml ? 'html' : 'text');

        // [content, is HTML]: the queue's signature, then the sending account's footer (always plain text).
        $signature = $this->signatureFor($ticket, $data);
        $extras = array_filter([
            [$signature?->body, (bool) $signature?->isHtml()],
            [$this->mailer->accountFor($ticket)?->footer, false],
        ], fn ($extra) => filled($extra[0]));

        foreach ($extras as [$extra, $extraIsHtml]) {
            if ($extraIsHtml) {
                $rendered = $this->placeholders->renderHtml($extra, $ticket, null, $by);
                $text .= "\n\n".MailHtml::toText($rendered);
                $html = $html !== null ? $html.'<div>'.$rendered.'</div>' : null;
            } else {
                $rendered = $this->placeholders->render($extra, $ticket, null, $by);
                $text .= "\n\n".$rendered;
                $html = $html !== null ? $html.'<p>'.MailHtml::fromText($rendered).'</p>' : null;
            }
        }

        if ($source = $quote ?? $forward) {
            $intro = $forward
                ? __('tickets.forward_header', ['from' => $source->from, 'date' => \App\Support\LocalTime::of($source->created_at)->toDayDateTimeString(), 'subject' => $source->subject])
                : __('tickets.quote_header', ['from' => $source->from, 'date' => \App\Support\LocalTime::of($source->created_at)->toDayDateTimeString()]);
            $sourceText = (string) ($source->body_text ?: MailHtml::toText($source->body_html));

            $text .= "\n\n".$intro."\n".($forward ? $sourceText : MailHtml::quoteText($sourceText));

            if ($html !== null) {
                $sourceHtml = $source->body_html ?: MailHtml::fromText($sourceText);
                $html .= '<p>'.e($intro).'</p><blockquote style="margin:0 0 0 .8ex;border-left:2px solid #ccc;padding-left:1ex">'.$sourceHtml.'</blockquote>';
            }
        }

        return [$html, trim($text)];
    }

    /**
     * The signature the agent picked: $data['signature_id'] is a signature id,
     * 0 for none, or missing/null for the queue's default signature.
     *
     * @param  array<string, mixed>  $data
     */
    private function signatureFor(Ticket $ticket, array $data): ?Signature
    {
        $choice = $data['signature_id'] ?? null;
        if ($choice === null || $choice === '') {
            return $ticket->queue?->signature;
        }

        return (int) $choice === 0 ? null : Signature::find((int) $choice);
    }

    /**
     * @return array{0: ?string, 1: string}
     */
    private function formatBody(string $body, string $format): array
    {
        if ($format === 'html') {
            $html = MailHtml::sanitize($body);

            return [$html, MailHtml::toText($html)];
        }

        return [null, trim(str_replace("\r\n", "\n", $body))];
    }

    private function subjectWithTag(Ticket $ticket, ?string $subject, string $prefix): string
    {
        $subject = trim((string) $subject) ?: $prefix.': '.$ticket->subject;
        $tag = $this->numbers->tag($ticket->number);

        return Str::limit(str_contains($subject, $tag) ? $subject : $subject.' '.$tag, 250, '');
    }

    /**
     * @param  list<UploadedFile>  $uploads
     */
    private function storeUploads(Ticket $ticket, TicketArticle $article, array $uploads): void
    {
        foreach ($uploads as $upload) {
            $path = $upload->storeAs("attachments/{$ticket->id}/{$article->id}", (string) Str::uuid(), 'local');

            $article->attachments()->create([
                'filename' => InboundProcessor::safeFilename($upload->getClientOriginalName()),
                'mime' => $upload->getMimeType() ?: 'application/octet-stream',
                'size' => $upload->getSize(),
                'path' => $path,
            ]);
        }
    }

    private function copyAttachment(Attachment $attachment, Ticket $ticket, TicketArticle $article): void
    {
        $path = "attachments/{$ticket->id}/{$article->id}/".Str::uuid();
        Storage::disk('local')->copy($attachment->path, $path);

        $article->attachments()->create([
            'filename' => $attachment->filename,
            'mime' => $attachment->mime,
            'size' => $attachment->size,
            'path' => $path,
            'content_id' => $attachment->content_id,
        ]);
    }
}
