<?php

namespace App\Models;

use App\Enums\TicketState;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Ticket extends Model
{
    /**
     * What recordHistory() saw change on this instance (status, queue, owner, …);
     * not stored. TicketService::update() empties it first and reads it afterwards.
     *
     * @var list<string>
     */
    public array $changedProperties = [];

    protected $fillable = [
        'number',
        'number_period',
        'number_seq',
        'subject',
        'queue_id',
        'status_id',
        'type_id',
        'owner_id',
        'customer_id',
        'mail_account_id',
        'priority',
        'source',
        'sla_id',
        'sla_manual',
        'last_activity_at',
    ];

    protected $attributes = [
        'number_period' => null,
        'number_seq' => null,
        'priority' => 3,
        'source' => 'email',
        'audit_enabled' => false,
        'type_id' => null,
        'merged_into_id' => null,
        'sla_id' => null,
        'sla_manual' => false,
        'sla_paused_seconds' => 0, // only paused time from before pauses were kept as ranges (sla_pauses)
        'sla_pauses' => null,
        'last_update_at' => null,
        'paused_at' => null,
        'pending_until' => null,
        'resumed_at' => null,
    ];

    protected function casts(): array
    {
        return [
            'audit_enabled' => 'boolean',
            'first_response_at' => 'datetime',
            'closed_at' => 'datetime',
            'last_activity_at' => 'datetime',
            'last_update_at' => 'datetime',
            'paused_at' => 'datetime',
            'pending_until' => 'datetime',
            'resumed_at' => 'datetime',
            'sla_manual' => 'boolean',
            'sla_paused_seconds' => 'integer',
            'sla_pauses' => 'array',
        ];
    }

    protected static function booted(): void
    {
        // The SLA comes from the queue: at creation, and when the ticket moves (unless chosen by hand).
        static::creating(function (Ticket $ticket) {
            $ticket->type_id ??= TicketType::defaultId();
        });

        static::saving(function (Ticket $ticket) {
            if ($ticket->sla_manual || ! $ticket->queue_id) {
                return;
            }
            if ((! $ticket->exists && $ticket->sla_id === null) || ($ticket->exists && $ticket->isDirty('queue_id'))) {
                $ticket->sla_id = Queue::whereKey($ticket->queue_id)->value('sla_id');
            }
        });
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(TicketType::class, 'type_id');
    }

    public function sla(): BelongsTo
    {
        return $this->belongsTo(Sla::class);
    }

    public function queue(): BelongsTo
    {
        return $this->belongsTo(Queue::class);
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(TicketStatus::class, 'status_id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function mailAccount(): BelongsTo
    {
        return $this->belongsTo(MailAccount::class);
    }

    public function articles(): HasMany
    {
        return $this->hasMany(TicketArticle::class)->orderBy('id');
    }

    public function history(): HasMany
    {
        return $this->hasMany(TicketHistory::class)->orderBy('id');
    }

    /**
     * Numbers the ticket had before the number format changed (rows of ticket_number_aliases).
     */
    public function numberAliases(): HasMany
    {
        return $this->hasMany(TicketNumberAlias::class);
    }

    /**
     * The ticket with this number now, or else the one that last had it in an earlier format.
     */
    public static function findByNumber(string $number): ?self
    {
        $ticket = static::where('number', $number)->first()
            ?? static::whereHas('numberAliases', fn ($q) => $q->where('number', $number))->latest('id')->first();

        return $ticket?->mergeTarget();
    }

    /**
     * The ticket this one was merged into (following merges of merges), or itself.
     */
    public function mergeTarget(): self
    {
        $ticket = $this;
        for ($i = 0; $i < 10 && $ticket->merged_into_id; $i++) {
            $ticket = static::find($ticket->merged_into_id) ?? $ticket;
        }

        return $ticket;
    }

    public function mergedInto(): BelongsTo
    {
        return $this->belongsTo(self::class, 'merged_into_id');
    }

    public function fieldValues(): HasMany
    {
        return $this->hasMany(CustomFieldValue::class);
    }

    /** Agents following this ticket (notified of customer replies and colleagues' notes). */
    public function followers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'ticket_followers')->withPivot('created_at');
    }

    /** "Related tickets" (stored in both directions, see TicketLinks). */
    public function related(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'ticket_links', 'ticket_id', 'related_ticket_id')->withPivot('created_by', 'created_at')->orderBy('tickets.id');
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'ticket_tag')->withPivot('created_at')->orderBy('slug');
    }

    /**
     * Changes the ticket's tags and records it in the history. With $replace
     * the list becomes exactly those names; otherwise $add and $remove apply.
     * Unknown names become new tags. Used by staff edits, bulk edits, the
     * pre-filter and event rules ($by is null for automatic changes).
     *
     * @param  list<string>  $add
     * @param  list<string>  $remove
     * @param  list<string>|null  $replace
     * @return bool whether anything changed
     */
    public function changeTags(array $add = [], array $remove = [], ?array $replace = null, ?User $by = null): bool
    {
        $current = $this->tags()->get();

        if ($replace !== null) {
            $target = Tag::findOrCreateMany(Tag::parse($replace));
        } else {
            $removeSlugs = array_map(Tag::slugFor(...), Tag::parse($remove));
            $target = $current->reject(fn (Tag $tag) => in_array($tag->slug, $removeSlugs, true))
                ->merge(Tag::findOrCreateMany(Tag::parse($add)))
                ->unique('id');
        }

        $added = array_diff($target->pluck('id')->all(), $current->pluck('id')->all());
        $removed = array_diff($current->pluck('id')->all(), $target->pluck('id')->all());

        if (! $added && ! $removed) {
            return false;
        }

        $this->tags()->detach($removed);
        $this->tags()->attach(array_fill_keys($added, ['created_at' => now()]));
        $this->unsetRelation('tags');

        $before = $current->pluck('name')->implode(', ');
        $after = $this->tags()->pluck('name')->implode(', ');
        $this->recordHistory('tags_changed', 'tags', $before !== '' ? $before : null, $after !== '' ? $after : null, $by);

        return true;
    }

    /**
     * Tickets a user may see: staff with "queue:all" all, other staff their queues, customers their own.
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return match (true) {
            $user->isStaff() && $user->hasPermission('queue:all') => $query,
            $user->isStaff() => $query->whereIn('queue_id', $user->accessibleQueueIds()),
            default => $query->where('customer_id', $user->id),
        };
    }

    /**
     * Statuses this ticket may move to from its current one.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, TicketStatus>
     */
    public function allowedStatuses(): \Illuminate\Database\Eloquent\Collection
    {
        $current = $this->status->state;

        return TicketStatus::selectable($this->status_id)->orderBy('position')->get()
            ->filter(fn (TicketStatus $s) => $current->canTransitionTo($s->state))
            ->values();
    }

    /**
     * Message ids of this ticket's mails, for References/In-Reply-To headers.
     *
     * @return list<string>
     */
    public function messageIds(): array
    {
        return $this->articles()->whereNotNull('message_id')->pluck('message_id')->all();
    }

    public function state(): TicketState
    {
        return $this->status->state;
    }

    /**
     * Moves the ticket to a status, enforcing the lifecycle rules.
     * History starts with the first new -> open move and is kept from then on;
     * tickets that go straight from new to closed/deleted get no audit trail.
     *
     * @return bool false when the transition is not allowed
     */
    public function transitionTo(TicketStatus $status, ?User $by = null): bool
    {
        $from = $this->status;

        if ($from->id === $status->id) {
            return true;
        }

        if (! $from->state->canTransitionTo($status->state)) {
            return false;
        }

        if (! $this->audit_enabled && $from->state === TicketState::New && $status->state === TicketState::Open) {
            $this->audit_enabled = true;
        }

        $this->status()->associate($status);
        $this->closed_at = $status->state === TicketState::Closed ? now() : null;

        // A pending date only means something while paused; reminder and auto-close statuses always have one.
        if ($status->state !== TicketState::Paused) {
            $this->pending_until = null;
        } elseif ($status->pending_action && ! $this->pending_until) {
            $this->pending_until = now()->addDay();
        }

        // SLA clocks stop while paused.
        if ($status->state === TicketState::Paused && $from->state !== TicketState::Paused) {
            $this->paused_at = now();
        } elseif ($from->state === TicketState::Paused && $this->paused_at) {
            // Kept as a range, so SLAs with business hours can measure it in their calendar.
            $this->sla_pauses = [...(array) $this->sla_pauses, [$this->paused_at->toIso8601String(), now()->toIso8601String()]];
            $this->paused_at = null;
            $this->resumed_at = now();
        }
        $this->save();

        $this->recordHistory('status_changed', 'status', $from->name, $status->name, $by);

        return true;
    }

    /**
     * Assigning or moving a ticket is real work on it, so from then on it keeps a
     * history even while it is still new (normally history starts at new → open).
     */
    public function startHistory(): void
    {
        if (! $this->audit_enabled) {
            $this->audit_enabled = true;
            $this->save();
        }
    }

    public function recordHistory(string $action, ?string $field = null, mixed $old = null, mixed $new = null, ?User $by = null): void
    {
        // Noted even without an audit trail, for the "ticket changed" event (TicketService::update).
        if (str_ends_with($action, '_changed')) {
            $this->changedProperties[] = substr($action, 0, -strlen('_changed'));
        }

        if (! $this->audit_enabled) {
            return;
        }

        $this->history()->create([
            'user_id' => $by?->id,
            'action' => $action,
            'field' => $field,
            'old_value' => is_scalar($old) || $old === null ? $old : json_encode($old),
            'new_value' => is_scalar($new) || $new === null ? $new : json_encode($new),
        ]);
    }
}
