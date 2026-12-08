<?php

namespace App\Models;

use App\Enums\TicketState;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A ticket status as staff see it, mapped to one lifecycle state. The comment
 * explains it to staff; inactive statuses cannot be chosen any more (tickets
 * that have one keep it). Built-in statuses are always active.
 */
class TicketStatus extends Model
{
    protected $fillable = ['name', 'slug', 'state', 'color', 'comment', 'active', 'pending_action', 'position', 'is_system'];

    /** Paused statuses: what happens at the ticket's pending date. */
    public const PENDING_ACTIONS = ['remind', 'close'];

    protected $attributes = [
        'comment' => null,
        'active' => true,
        'pending_action' => null,
    ];

    protected function casts(): array
    {
        return [
            'state' => TicketState::class,
            'is_system' => 'boolean',
            'active' => 'boolean',
        ];
    }

    public function tickets(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Ticket::class, 'status_id');
    }

    /**
     * Statuses that can be chosen, plus the given one (a ticket's current status).
     */
    public function scopeSelectable(Builder $query, ?int $including = null): Builder
    {
        return $query->where(fn ($q) => $q->where('active', true)->when($including, fn ($q) => $q->orWhere('id', $including)));
    }

    /**
     * The first active status (by position) that maps to the given lifecycle state.
     */
    public static function forState(TicketState $state): self
    {
        return static::where('state', $state)->orderByDesc('active')->orderBy('position')->orderBy('id')->firstOrFail();
    }
}
