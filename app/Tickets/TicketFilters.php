<?php

namespace App\Tickets;

use App\Enums\TicketState;
use App\Models\CustomFieldValue;
use App\Models\Organization;
use App\Models\Queue;
use App\Models\Tag;
use App\Models\Ticket;
use App\Models\TicketStatus;
use App\Models\TicketType;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * The predefined ticket filters (all, mine, one per queue) plus the
 * state/search/sort options of the ticket list.
 */
class TicketFilters
{
    public const STATES = [
        'active' => [TicketState::New, TicketState::Open, TicketState::Paused],
        'new' => [TicketState::New],
        'closed' => [TicketState::Closed],
        'deleted' => [TicketState::Deleted],
        'all' => null,
    ];

    public const SORTS = [
        'activity' => ['last_activity_at', 'desc'],
        'created' => ['created_at', 'desc'],
        'oldest' => ['created_at', 'asc'],
        'priority' => ['priority', 'asc'],
        'number' => ['id', 'desc'],
    ];

    /** Sortable columns => the direction of the first click (dates newest first, the oldest ticket first for age). */
    public const COLUMN_SORTS = [
        'subject' => 'asc',
        'number' => 'desc',
        'customer' => 'asc',
        'customer_email' => 'asc',
        'organization' => 'asc',
        'queue' => 'asc',
        'status' => 'asc',
        'priority' => 'asc',
        'owner' => 'asc',
        'age' => 'desc',
        'created' => 'desc',
        'activity' => 'desc',
        'source' => 'asc',
        'type' => 'asc',
    ];

    /**
     * Sidebar entries with the number of active tickets in each.
     *
     * @return list<array{key: string, label: string, icon: string, count: int, depth: int}>
     */
    public function sidebar(User $user): array
    {
        $active = fn () => Ticket::query()->visibleTo($user)->whereHas('status', fn ($q) => $q->whereIn('state', self::STATES['active']));

        $entries = [
            ['key' => 'all', 'label' => __('tickets.filter_all'), 'icon' => '📥', 'count' => $active()->count(), 'depth' => 0],
            ['key' => 'mine', 'label' => __('tickets.filter_mine'), 'icon' => '👤', 'count' => $active()->where('owner_id', $user->id)->count(), 'depth' => 0],
            ['key' => 'unassigned', 'label' => __('tickets.filter_unassigned'), 'icon' => '❔', 'count' => $active()->whereNull('owner_id')->count(), 'depth' => 0],
        ];

        $counts = $active()->selectRaw('queue_id, count(*) as total')->groupBy('queue_id')->pluck('total', 'queue_id');

        foreach (Queue::tree($user->accessibleQueueIds()) as $queue) {
            $entries[] = [
                'key' => 'queue-'.$queue->id,
                'label' => $queue->name,
                'icon' => $queue->icon ?: '📁',
                'count' => (int) ($counts[$queue->id] ?? 0),
                'depth' => $queue->depth,
            ];
        }

        return $entries;
    }

    /**
     * @param  array<string, mixed>  $params  filter, state, q, tag, sort
     */
    public function apply(Builder $query, User $user, array $params): Builder
    {
        $query->visibleTo($user);

        $filter = (string) ($params['filter'] ?? 'all');

        if ($filter === 'mine') {
            $query->where('owner_id', $user->id);
        } elseif ($filter === 'unassigned') {
            $query->whereNull('owner_id');
        } elseif (preg_match('/^queue-(\d+)$/', $filter, $m)) {
            $query->where('queue_id', (int) $m[1]);
        }

        // "all" maps to null (no state filter), so check the key rather than using ??.
        $state = $params['state'] ?? 'active';
        $states = array_key_exists($state, self::STATES) ? self::STATES[$state] : self::STATES['active'];

        if ($states !== null) {
            $query->whereHas('status', fn ($q) => $q->whereIn('state', $states));
        }

        if ($search = trim((string) ($params['q'] ?? ''))) {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $query->where(fn ($q) => $q
                ->where('number', 'like', $like)
                ->orWhereHas('numberAliases', fn ($a) => $a->where('number', $search))
                ->orWhere('subject', 'like', $like)
                ->orWhereHas('customer', fn ($c) => $c->where('email', 'like', $like)->orWhere('name', 'like', $like)
                    ->orWhereHas('organization', fn ($o) => $o->where('name', 'like', $like)))
                ->orWhereHas('tags', fn ($t) => $t->where('slug', 'like', mb_strtolower($like))));
        }

        // A tag name or slug; matching is case-insensitive.
        if (($tag = Tag::slugFor((string) ($params['tag'] ?? ''))) !== '') {
            $query->whereHas('tags', fn ($t) => $t->where('slug', $tag));
        }

        [$key, $direction] = self::sortOf($params['sort'] ?? null);
        $this->orderBy($query, $key, $direction);

        return $query->orderByDesc('id');
    }

    /**
     * The column and direction of a "sort" value: a preset of the sort menu
     * ("activity", "oldest", …) or a column with a direction ("queue:asc").
     *
     * @return array{0: string, 1: 'asc'|'desc'}
     */
    public static function sortOf(?string $sort): array
    {
        if ($sort === 'oldest') {
            return ['created', 'asc'];
        }

        [$key, $direction] = explode(':', (string) $sort, 2) + [1 => null];

        if (! self::sortable($key)) {
            return ['activity', 'desc'];
        }

        return [$key, in_array($direction, ['asc', 'desc'], true) ? $direction : self::COLUMN_SORTS[$key] ?? 'asc'];
    }

    /** Columns of the list that can be sorted (custom fields too; the SLA cannot). */
    public static function sortable(?string $column): bool
    {
        return array_key_exists((string) $column, self::COLUMN_SORTS) || preg_match('/^field:\d+$/', (string) $column) === 1;
    }

    /** The "sort" value a click on a column header asks for: its default direction, or the reverse when it is already sorted by it. */
    public static function sortLink(string $column, ?string $current): string
    {
        [$key, $direction] = self::sortOf($current);
        $default = self::COLUMN_SORTS[$column] ?? 'asc';

        return $column.':'.($key === $column ? ($direction === 'asc' ? 'desc' : 'asc') : $default);
    }

    private function orderBy(Builder $query, string $key, string $direction): void
    {
        $customer = fn (string $column) => User::query()->select($column)->whereColumn('users.id', 'tickets.customer_id')->limit(1);

        match ($key) {
            'subject', 'priority', 'source' => $query->orderBy($key, $direction),
            'number' => $query->orderBy('id', $direction),
            'created' => $query->orderBy('created_at', $direction),
            // Age is the other way round: the oldest ticket has the highest age.
            'age' => $query->orderBy('created_at', $direction === 'asc' ? 'desc' : 'asc'),
            'activity' => $query->orderBy('last_activity_at', $direction),
            'customer' => $query->orderBy($customer('name'), $direction),
            'customer_email' => $query->orderBy($customer('email'), $direction),
            'owner' => $query->orderBy(User::query()->select('name')->whereColumn('users.id', 'tickets.owner_id')->limit(1), $direction),
            'organization' => $query->orderBy(Organization::query()->select('organizations.name')
                ->join('users', 'users.organization_id', '=', 'organizations.id')
                ->whereColumn('users.id', 'tickets.customer_id')->limit(1), $direction),
            'queue' => $query->orderBy(Queue::query()->select('name')->whereColumn('queues.id', 'tickets.queue_id')->limit(1), $direction),
            // Statuses in the order the admins gave them.
            'status' => $query->orderBy(TicketStatus::query()->select('position')->whereColumn('ticket_statuses.id', 'tickets.status_id')->limit(1), $direction),
            'type' => $query->orderBy(TicketType::query()->select('name')->whereColumn('ticket_types.id', 'tickets.type_id')->limit(1), $direction),
            default => $query->orderBy(CustomFieldValue::query()->select('value')
                ->whereColumn('custom_field_values.ticket_id', 'tickets.id')
                ->where('custom_field_id', (int) substr($key, 6))->limit(1), $direction),
        };
    }
}
