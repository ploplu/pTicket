<?php

namespace App\Tickets;

use App\Enums\TicketState;
use App\Events\PendingReached;
use App\Events\Rules\EventRuleEngine;
use App\Models\EventRule;
use App\Models\Ticket;
use App\Models\TicketStatus;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Time-based events, checked every minute by the scheduler:
 *
 * sla_warning / sla_breached: an SLA clock of an unsolved ticket entered its
 *   last quarter or went overdue. Fires once per clock cycle (the update
 *   clock starts a new cycle at every answer).
 * ticket_idle: a new or open ticket had no activity for the rule's hours.
 *   Fires once per rule and idle period (any activity starts a new one).
 *
 * A row in ticket_rule_events remembers what already fired.
 */
class TimeEvents
{
    public function __construct(private readonly EventRuleEngine $engine) {}

    /**
     * @return array{sla: int, idle: int} how many events fired
     */
    public function run(): array
    {
        $fired = ['pending' => $this->pending(), 'sla' => 0, 'idle' => 0];

        $slaRules = EventRule::where('active', true)->whereIn('trigger', ['sla_warning', 'sla_breached'])->exists();
        if ($slaRules) {
            Ticket::query()->whereNotNull('sla_id')
                ->whereHas('status', fn ($q) => $q->whereIn('state', [TicketState::New->value, TicketState::Open->value]))
                ->with(['sla.calendar', 'status', 'type', 'customer', 'queue', 'owner'])
                ->chunkById(200, function ($tickets) use (&$fired) {
                    foreach ($tickets as $ticket) {
                        $fired['sla'] += $this->slaEvents($ticket);
                    }
                });
        }

        foreach (EventRule::where('active', true)->where('trigger', 'ticket_idle')->whereNotNull('hours')->with('actions')->get() as $rule) {
            Ticket::query()
                ->whereHas('status', fn ($q) => $q->whereIn('state', [TicketState::New->value, TicketState::Open->value]))
                ->where('last_activity_at', '<=', now()->subHours($rule->hours))
                ->with(['status', 'type', 'customer', 'queue', 'owner'])
                ->chunkById(200, function ($tickets) use ($rule, &$fired) {
                    foreach ($tickets as $ticket) {
                        if ($this->once($ticket, "idle:{$rule->id}:".$ticket->last_activity_at->getTimestamp())) {
                            $this->engine->run('ticket_idle', $ticket, only: $rule);
                            $fired['idle']++;
                        }
                    }
                });
        }

        return $fired;
    }

    /**
     * Paused tickets whose pending date passed: reminder statuses reopen the
     * ticket (and fire "pending_reached"), auto-close statuses close it.
     */
    private function pending(): int
    {
        $done = 0;

        Ticket::query()->where('pending_until', '<=', now())
            ->whereHas('status', fn ($q) => $q->where('state', TicketState::Paused->value)->whereNotNull('pending_action'))
            ->with(['status', 'type', 'customer', 'queue', 'owner'])
            ->chunkById(200, function ($tickets) use (&$done) {
                foreach ($tickets as $ticket) {
                    $action = $ticket->status->pending_action;
                    $ticket->startHistory();
                    $ticket->recordHistory('pending_reached', 'pending_until', null, __('tickets.pending.actions.'.$action));
                    $ticket->transitionTo(TicketStatus::forState($action === 'close' ? TicketState::Closed : TicketState::Open));
                    $ticket->forceFill(['last_activity_at' => now()])->save();

                    if ($action === 'remind') {
                        event(new PendingReached($ticket));
                        $this->engine->run('pending_reached', $ticket);
                    }
                    $done++;
                }
            });

        return $done;
    }

    private function slaEvents(Ticket $ticket): int
    {
        $fired = 0;

        foreach (SlaClock::for($ticket) as $clock) {
            $trigger = match ($clock['state']) {
                'warning' => 'sla_warning',
                'overdue' => 'sla_breached',
                default => null,
            };
            if (! $trigger) {
                continue;
            }

            // The cycle: the update clock restarts at every answer and after pauses.
            $cycle = $clock['metric'] === 'update'
                ? (int) collect([$ticket->last_update_at, $ticket->first_response_at, $ticket->created_at, $ticket->resumed_at])->filter()->max()?->getTimestamp()
                : (int) $ticket->created_at->getTimestamp();

            // A breach also counts as "due soon" having passed, so a late check never sends both.
            if ($trigger === 'sla_breached') {
                $this->once($ticket, "sla_warning:{$clock['metric']}:{$cycle}");
            }

            if ($this->once($ticket, "{$trigger}:{$clock['metric']}:{$cycle}")) {
                $this->engine->run($trigger, $ticket, extra: ['sla_metric' => [$clock['metric']]]);
                $fired++;
            }
        }

        return $fired;
    }

    /**
     * Records that an event fired; false if it had already.
     */
    private function once(Ticket $ticket, string $key): bool
    {
        try {
            DB::table('ticket_rule_events')->insert(['ticket_id' => $ticket->id, 'key' => $key, 'fired_at' => now()]);

            return true;
        } catch (UniqueConstraintViolationException) {
            return false;
        }
    }
}
