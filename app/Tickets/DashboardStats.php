<?php

namespace App\Tickets;

use App\Enums\TicketState;
use App\Models\Queue;
use App\Models\Ticket;
use App\Models\TicketArticle;
use App\Models\TicketStatus;
use App\Models\User;
use App\Support\LocalTime;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Figures for the staff dashboard. Everything is limited to the tickets the
 * user may see, and date maths happens in PHP so SQLite and MySQL agree.
 */
class DashboardStats
{
    public const RESPONSE_DAYS = 30;

    public const CHART_DAYS = 14;

    /** Queues with their own colour in the mail chart (see .mq-* in app.css); the rest are "other". */
    public const MAIL_COLORS = 7;

    private CarbonImmutable $now;

    public function __construct(private readonly User $user, ?CarbonImmutable $now = null)
    {
        $this->now = ($now ?? CarbonImmutable::now())->setTimezone(LocalTime::tz());
    }

    /**
     * A local boundary as a value comparable with stored timestamps: the query
     * builder writes dates verbatim, so convert to the storage timezone first.
     */
    private function stored(CarbonImmutable $local): CarbonImmutable
    {
        return $local->setTimezone(config('app.timezone'));
    }

    private function local(mixed $stored): CarbonImmutable
    {
        return CarbonImmutable::parse($stored, config('app.timezone'))->setTimezone(LocalTime::tz());
    }

    private function tickets(): Builder
    {
        return Ticket::query()->visibleTo($this->user);
    }

    private function inStates(Builder $query, array $states): Builder
    {
        return $query->whereHas('status', fn ($q) => $q->whereIn('state', $states));
    }

    private function active(): Builder
    {
        return $this->inStates($this->tickets(), TicketFilters::STATES['active']);
    }

    /** Tickets that are not in the trash: spam and deleted noise would distort the counts. */
    private function notDeleted(): Builder
    {
        return $this->tickets()->whereHas('status', fn ($q) => $q->where('state', '!=', TicketState::Deleted));
    }

    /**
     * Ticket totals for every status, in the configured order.
     *
     * @return Collection<int, array{status: TicketStatus, count: int}>
     */
    public function byStatus(): Collection
    {
        $counts = $this->tickets()->selectRaw('status_id, count(*) as total')->groupBy('status_id')->pluck('total', 'status_id');

        return TicketStatus::query()->orderBy('position')->orderBy('id')->get()
            ->map(fn (TicketStatus $status) => ['status' => $status, 'count' => (int) ($counts[$status->id] ?? 0)]);
    }

    /**
     * Active tickets per accessible queue, split by state.
     *
     * @return Collection<int, array{queue: Queue, new: int, open: int, paused: int, total: int}>
     */
    public function perQueue(): Collection
    {
        $stateOf = TicketStatus::query()->pluck('state', 'id')->map(fn ($state) => $state instanceof TicketState ? $state->value : $state);

        $rows = $this->active()
            ->selectRaw('queue_id, status_id, count(*) as total')
            ->groupBy('queue_id', 'status_id')
            ->toBase()
            ->get()
            ->groupBy('queue_id');

        return Queue::tree($this->user->accessibleQueueIds())->map(function (Queue $queue) use ($rows, $stateOf) {
            $row = ['queue' => $queue, 'new' => 0, 'open' => 0, 'paused' => 0];

            foreach ($rows->get($queue->id, []) as $group) {
                $row[$stateOf[$group->status_id]] += (int) $group->total;
            }

            return $row + ['total' => $row['new'] + $row['open'] + $row['paused']];
        });
    }

    public function myActiveCount(): int
    {
        return $this->active()->where('owner_id', $this->user->id)->count();
    }

    /**
     * The user's own active tickets, most urgent first.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, Ticket>
     */
    public function myActive(int $limit = 8): \Illuminate\Database\Eloquent\Collection
    {
        return $this->active()
            ->where('owner_id', $this->user->id)
            ->with(['status', 'queue', 'customer'])
            ->orderBy('priority')
            ->orderByDesc('last_activity_at')
            ->limit($limit)
            ->get();
    }

    public function unassignedCount(): int
    {
        return $this->active()->whereNull('owner_id')->count();
    }

    public function newToday(): int
    {
        return $this->notDeleted()->where('created_at', '>=', $this->stored($this->now->startOfDay()))->count();
    }

    public function newThisWeek(): int
    {
        return $this->notDeleted()->where('created_at', '>=', $this->stored($this->now->startOfWeek(CarbonImmutable::MONDAY)))->count();
    }

    /**
     * Average time to the first answer for tickets created in the last
     * RESPONSE_DAYS days that have been answered.
     *
     * @return array{seconds: ?int, count: int}
     */
    public function firstResponse(): array
    {
        $total = 0;
        $count = 0;

        $this->notDeleted()
            ->where('created_at', '>=', $this->stored($this->now->subDays(self::RESPONSE_DAYS)))
            ->whereNotNull('first_response_at')
            ->toBase()
            ->select(['created_at', 'first_response_at'])
            ->orderBy('id')
            ->lazy(500)
            ->each(function ($row) use (&$total, &$count) {
                $total += max(0, CarbonImmutable::parse($row->first_response_at)->getTimestamp() - CarbonImmutable::parse($row->created_at)->getTimestamp());
                $count++;
            });

        return ['seconds' => $count ? intdiv($total, $count) : null, 'count' => $count];
    }

    /**
     * Created and closed tickets per day for the last CHART_DAYS days (oldest first).
     *
     * @return list<array{date: CarbonImmutable, created: int, closed: int}>
     */
    public function daily(): array
    {
        $start = $this->now->startOfDay()->subDays(self::CHART_DAYS - 1);
        $days = [];

        for ($day = $start; $day <= $this->now; $day = $day->addDay()) {
            $days[$day->toDateString()] = ['date' => $day, 'created' => 0, 'closed' => 0];
        }

        $tally = function (Builder $query, string $column) use (&$days, $start) {
            $query->where($column, '>=', $this->stored($start))->toBase()->pluck($column)->each(function ($value) use (&$days, $column) {
                $key = $this->local($value)->toDateString();

                if (isset($days[$key])) {
                    $days[$key][$column === 'created_at' ? 'created' : 'closed']++;
                }
            });
        };

        $tally($this->notDeleted(), 'created_at');
        $tally($this->tickets()->whereNotNull('closed_at'), 'closed_at');

        return array_values($days);
    }

    /**
     * Mails received and sent in the current week (Monday to Sunday) or calendar
     * month, per day and per queue. Days after today are included with zeros so
     * the chart always covers the whole period. The busiest queues get their own
     * colour; the rest are summed up as "other" (queue id 0).
     *
     * @param  'week'|'month'  $period
     * @return array{
     *     start: CarbonImmutable,
     *     days: list<array{date: CarbonImmutable, future: bool, queues: array<int, int>, total: int}>,
     *     queues: list<array{id: int, name: string, received: int, sent: int, color: int}>,
     *     received: int,
     *     sent: int,
     *     max: int,
     * }
     */
    public function mail(string $period): array
    {
        $start = $period === 'month' ? $this->now->startOfMonth() : $this->now->startOfWeek(CarbonImmutable::MONDAY);
        $end = $period === 'month' ? $this->now->endOfMonth() : $start->addDays(6)->endOfDay();

        $days = [];
        for ($day = $start; $day <= $end; $day = $day->addDay()) {
            $days[$day->toDateString()] = ['date' => $day, 'future' => $day->gt($this->now), 'queues' => [], 'total' => 0];
        }

        $received = [];
        $sent = [];

        TicketArticle::query()->toBase()
            ->join('tickets', 'tickets.id', '=', 'ticket_articles.ticket_id')
            ->whereIn('ticket_articles.ticket_id', $this->notDeleted()->select('tickets.id'))
            ->whereIn('ticket_articles.type', ['inbound', 'outbound'])
            ->where('ticket_articles.created_at', '>=', $this->stored($start))
            ->where('ticket_articles.created_at', '<=', $this->stored($end))
            ->select(['ticket_articles.created_at', 'ticket_articles.type', 'tickets.queue_id'])
            ->orderBy('ticket_articles.id')
            ->lazy(1000)
            ->each(function ($row) use (&$days, &$received, &$sent) {
                $queue = (int) $row->queue_id;

                if ($row->type === 'outbound') {
                    $sent[$queue] = ($sent[$queue] ?? 0) + 1;

                    return;
                }

                $received[$queue] = ($received[$queue] ?? 0) + 1;
                $key = $this->local($row->created_at)->toDateString();
                if (isset($days[$key])) {
                    $days[$key]['queues'][$queue] = ($days[$key]['queues'][$queue] ?? 0) + 1;
                    $days[$key]['total']++;
                }
            });

        // Queues with mail, busiest first; beyond the palette everything becomes "other".
        $names = Queue::query()->whereIn('id', array_keys($received + $sent))->pluck('name', 'id');
        $ids = array_keys($received + $sent);
        usort($ids, fn ($a, $b) => [($received[$b] ?? 0), ($sent[$b] ?? 0)] <=> [($received[$a] ?? 0), ($sent[$a] ?? 0)] ?: $a <=> $b);

        $queues = [];
        $other = ['id' => 0, 'name' => __('dashboard.other_queues'), 'received' => 0, 'sent' => 0, 'color' => self::MAIL_COLORS];
        $colorOf = [];

        foreach ($ids as $i => $id) {
            if ($i < self::MAIL_COLORS) {
                $colorOf[$id] = $i;
                $queues[] = ['id' => $id, 'name' => (string) ($names[$id] ?? '#'.$id), 'received' => $received[$id] ?? 0, 'sent' => $sent[$id] ?? 0, 'color' => $i];
            } else {
                $colorOf[$id] = self::MAIL_COLORS;
                $other['received'] += $received[$id] ?? 0;
                $other['sent'] += $sent[$id] ?? 0;
            }
        }
        if ($other['received'] || $other['sent']) {
            $queues[] = $other;
        }

        // Re-key each day's counts by colour slot, in legend order, so the view can stack them.
        foreach ($days as &$day) {
            $stack = [];
            foreach ($day['queues'] as $id => $count) {
                $stack[$colorOf[$id]] = ($stack[$colorOf[$id]] ?? 0) + $count;
            }
            ksort($stack);
            $day['queues'] = $stack;
        }
        unset($day);

        return [
            'start' => $start,
            'days' => array_values($days),
            'queues' => $queues,
            'received' => array_sum($received),
            'sent' => array_sum($sent),
            'max' => max(1, ...array_column($days, 'total')),
        ];
    }

    /**
     * "45 min", "3 h 20 min", "2 d 4 h".
     */
    public static function duration(?int $seconds): string
    {
        if ($seconds === null) {
            return '–';
        }

        $minutes = intdiv($seconds, 60);

        return match (true) {
            $minutes < 1 => __('dashboard.under_a_minute'),
            $minutes < 60 => __('dashboard.minutes', ['m' => $minutes]),
            $minutes < 1440 => __('dashboard.hours', ['h' => intdiv($minutes, 60), 'm' => $minutes % 60]),
            default => __('dashboard.days', ['d' => intdiv($minutes, 1440), 'h' => intdiv($minutes % 1440, 60)]),
        };
    }
}
