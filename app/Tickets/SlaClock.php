<?php

namespace App\Tickets;

use App\Enums\TicketState;
use App\Models\Calendar;
use App\Models\Sla;
use App\Models\Ticket;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * The SLA clocks of a ticket. With a calendar on the SLA only business hours
 * count (outside holidays); without one, every hour counts. Time spent in a
 * paused status never counts.
 *
 * first_response: from creation until the first answer to the customer.
 * update:         while open, from the last answer (or the end of the last
 *                 pause) until the next answer.
 * solution:       from creation until the ticket is closed.
 *
 * Each clock: state met | missed (done late) | running | warning (less than
 * a quarter of the time left) | overdue | paused.
 */
class SlaClock
{
    /** Share of the time left below which a running clock warns. */
    public const WARNING_SHARE = 0.25;

    /**
     * minutes: time left (running, warning, paused) or over (overdue, missed).
     *
     * @return list<array{metric: string, hours: int, due: CarbonInterface, done: ?CarbonInterface, state: string, minutes: int}>
     */
    public static function for(Ticket $ticket, ?CarbonInterface $now = null): array
    {
        $sla = $ticket->sla;
        $state = $ticket->status?->state;

        if (! $sla instanceof Sla || $state === TicketState::Deleted) {
            return [];
        }

        $now = CarbonImmutable::instance($now ?? now());
        $calendar = $sla->calendar;
        $paused = $state === TicketState::Paused && $ticket->paused_at;
        $clocks = [];

        foreach (Sla::METRICS as $metric) {
            $hours = $sla->hours($metric);
            if (! $hours) {
                continue;
            }

            if ($metric === 'update') {
                // Only measured while open; restarts at every answer and after every pause.
                if ($state !== TicketState::Open) {
                    continue;
                }
                $start = CarbonImmutable::instance(collect([$ticket->last_update_at ?? $ticket->first_response_at ?? $ticket->created_at, $ticket->resumed_at])->filter()->max());
                $done = null;
                $pausedMinutes = 0;
            } else {
                $start = CarbonImmutable::instance($ticket->created_at);
                $done = $metric === 'first_response' ? $ticket->first_response_at : ($state === TicketState::Closed ? $ticket->closed_at : null);
                $pausedMinutes = self::pausedMinutes($ticket, $calendar, $start, $done ? CarbonImmutable::instance($done) : $now, $now);
            }

            $budget = $hours * 60;
            $end = $done ? CarbonImmutable::instance($done) : $now;
            $used = self::minutes($calendar, $start, $end) - $pausedMinutes;
            $due = self::add($calendar, $start, $budget + $pausedMinutes);

            $clocks[] = self::clock($metric, $hours, $due, $done, $budget - $used, $paused && ! $done);
        }

        return $clocks;
    }

    /**
     * The most urgent clock still running (overdue first, then the nearest), for the ticket list.
     *
     * @return array{metric: string, hours: int, due: CarbonInterface, done: ?CarbonInterface, state: string, minutes: int}|null
     */
    public static function mostUrgent(Ticket $ticket, ?CarbonInterface $now = null): ?array
    {
        $open = array_filter(self::for($ticket, $now), fn ($c) => in_array($c['state'], ['overdue', 'warning', 'running', 'paused'], true));

        usort($open, fn ($a, $b) => [$a['state'] !== 'overdue', $a['due']->getTimestamp()] <=> [$b['state'] !== 'overdue', $b['due']->getTimestamp()]);

        return $open[0] ?? null;
    }

    /**
     * "3 h", "45 min" or "2 d 4 h".
     */
    public static function duration(int $minutes): string
    {
        $minutes = abs($minutes);

        return match (true) {
            $minutes < 60 => __('tickets.sla.minutes', ['n' => $minutes]),
            $minutes < 48 * 60 => __('tickets.sla.hours', ['n' => intdiv($minutes, 60)]),
            default => __('tickets.sla.days', ['d' => intdiv($minutes, 1440), 'h' => intdiv($minutes % 1440, 60)]),
        };
    }

    /**
     * Minutes spent paused after $start (and before $until): the recorded pauses,
     * the pause going on now, and paused time recorded before pauses were kept as ranges.
     */
    private static function pausedMinutes(Ticket $ticket, ?Calendar $calendar, CarbonImmutable $start, CarbonImmutable $until, CarbonImmutable $now): int
    {
        $ranges = (array) $ticket->sla_pauses;
        if ($ticket->paused_at && $ticket->status?->state === TicketState::Paused) {
            $ranges[] = [$ticket->paused_at->toIso8601String(), $now->toIso8601String()];
        }

        $minutes = intdiv((int) $ticket->sla_paused_seconds, 60);
        foreach ($ranges as [$from, $to]) {
            $from = CarbonImmutable::parse($from)->max($start);
            $to = CarbonImmutable::parse($to)->min($until);
            $minutes += self::minutes($calendar, $from, $to);
        }

        return $minutes;
    }

    private static function minutes(?Calendar $calendar, CarbonImmutable $from, CarbonImmutable $to): int
    {
        if ($to <= $from) {
            return 0;
        }

        return $calendar ? $calendar->minutesBetween($from, $to) : (int) floor($from->diffInMinutes($to));
    }

    private static function add(?Calendar $calendar, CarbonImmutable $from, int $minutes): CarbonImmutable
    {
        return $calendar ? $calendar->addMinutes($from, $minutes) : $from->addMinutes($minutes);
    }

    /**
     * @return array{metric: string, hours: int, due: CarbonInterface, done: ?CarbonInterface, state: string, minutes: int}
     */
    private static function clock(string $metric, int $hours, CarbonImmutable $due, ?CarbonInterface $done, int $left, bool $paused): array
    {
        if ($done) {
            return ['metric' => $metric, 'hours' => $hours, 'due' => $due, 'done' => $done, 'state' => $left < 0 ? 'missed' : 'met', 'minutes' => $left < 0 ? -$left : 0];
        }

        $state = match (true) {
            $left < 0 => 'overdue',
            $paused => 'paused',
            $left < $hours * 60 * self::WARNING_SHARE => 'warning',
            default => 'running',
        };

        return ['metric' => $metric, 'hours' => $hours, 'due' => $due, 'done' => null, 'state' => $state, 'minutes' => $left];
    }
}
