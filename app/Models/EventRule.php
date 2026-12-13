<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * "When <trigger> happens and all <conditions> match, run <actions>."
 *
 * conditions: list of {field, operator, value}; see App\Events\Rules\EventRuleEngine.
 * hours: for "ticket_idle", the hours without activity before the rule runs.
 */
class EventRule extends Model
{
    public const TRIGGERS = ['mail_received', 'ticket_created', 'ticket_updated', 'ticket_trashed', 'sla_warning', 'sla_breached', 'ticket_idle', 'pending_reached'];

    /** What can have changed, for the "changed" condition of ticket_updated / ticket_trashed. */
    public const CHANGES = ['status', 'queue', 'owner', 'type', 'sla', 'priority', 'field', 'tags', 'pending'];

    /** Triggers checked every minute by the scheduler (ticket:time-events) instead of reacting to mail. */
    public const TIME_TRIGGERS = ['sla_warning', 'sla_breached', 'ticket_idle', 'pending_reached'];

    protected $fillable = ['name', 'trigger', 'hours', 'conditions', 'active', 'position'];

    protected $attributes = [
        'active' => true,
        'position' => 0,
        'hours' => null,
    ];

    protected function casts(): array
    {
        return [
            'conditions' => 'array',
            'active' => 'boolean',
        ];
    }

    public function actions(): HasMany
    {
        return $this->hasMany(EventAction::class)->orderBy('position')->orderBy('id');
    }
}
