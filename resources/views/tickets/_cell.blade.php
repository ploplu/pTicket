{{-- One cell of the ticket list: $column is a key from App\Tickets\TicketColumns. --}}
@switch($column)
    @case('subject')
        <span class="cell-subject" role="cell">
            <a href="{{ route('tickets.show', $ticket) }}">{{ $ticket->subject }}</a>
            @if ($ticket->tags->isNotEmpty())
                <span class="tag-list">@include('tickets._tags', ['tags' => $ticket->tags, 'query' => ['filter' => $params['filter'], 'state' => $params['state'], 'sort' => $params['sort']]])</span>
            @endif
        </span>
        @break
    @case('number')
        <span class="cell-number muted small" role="cell">{{ $ticket->number }}</span>
        @break
    @case('customer')
        <span class="cell-customer small" role="cell">{{ $ticket->customer?->name }}</span>
        @break
    @case('customer_email')
        <span class="cell-extra small" role="cell">{{ $ticket->customer?->email }}</span>
        @break
    @case('queue')
        <span class="cell-queue small" role="cell">
            @if ($ticket->queue)
                <a href="{{ route('tickets.index', ['filter' => 'queue-'.$ticket->queue->id, 'state' => $params['state'], 'sort' => $params['sort']]) }}">{{ $ticket->queue->name }}</a>
            @else
                —
            @endif
        </span>
        @break
    @case('status')
        <span class="cell-status" role="cell">@include('tickets._badge', ['status' => $ticket->status]) @include('tickets._pending')</span>
        @break
    @case('priority')
        <span class="cell-extra small" role="cell">{{ __('tickets.priorities.'.$ticket->priority) }}</span>
        @break
    @case('owner')
        <span class="cell-owner small" role="cell">
            @if ($ticket->owner)
                <img class="avatar avatar-xs" src="{{ $ticket->owner->avatarUrl(40) }}" alt="" width="20" height="20"> {{ $ticket->owner->name }}
            @else
                <span class="muted">{{ __('tickets.unassigned') }}</span>
            @endif
        </span>
        @break
    @case('age')
        <span class="cell-age small" role="cell" title="{{ \App\Support\LocalTime::format($ticket->created_at) }}">{{ \App\Tickets\TicketColumns::age($ticket->created_at) }}</span>
        @break
    @case('created')
        <span class="cell-extra muted small" role="cell">{{ \App\Support\LocalTime::format($ticket->created_at) }}</span>
        @break
    @case('activity')
        <span class="cell-activity muted small" role="cell" title="{{ \App\Support\LocalTime::format($ticket->last_activity_at) }}">{{ $ticket->last_activity_at?->diffForHumans() }}</span>
        @break
    @case('source')
        <span class="cell-extra cell-source" role="cell">@include('tickets._source', ['source' => $ticket->source])</span>
        @break
    @case('organization')
        <span class="cell-extra small" role="cell">{{ $ticket->customer?->organization?->name ?? '—' }}</span>
        @break
    @case('type')
        <span class="cell-extra small" role="cell">{{ $ticket->type?->label() ?? '—' }}</span>
        @break
    @case('sla')
        <span class="cell-extra cell-sla" role="cell">
            @if ($clock = \App\Tickets\SlaClock::mostUrgent($ticket))@include('tickets._sla_badge', ['clock' => $clock])@else<span class="muted">—</span>@endif
        </span>
        @break
    @default
        @php($field = $columnFields[(int) substr($column, 6)] ?? null)
        <span class="cell-extra small" role="cell">{{ $field ? \App\Tickets\TicketColumns::fieldValue($field, $fieldValues[$field->id] ?? null) : '' }}</span>
@endswitch
