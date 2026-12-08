{{-- One line of the ticket history: when, who, what changed from → to. --}}
@php
    $kind = __('tickets.history_actions.'.$entry->action);
    $known = is_array($kind);
    // Owners: nobody = "Unassigned"; priorities: their label; everything else as stored.
    $show = function ($value) use ($entry) {
        if ($entry->action === 'owner_changed' && $value === null) {
            return __('tickets.unassigned');
        }
        if ($entry->action === 'sla_changed' && $value === null) {
            return __('tickets.sla.none');
        }
        if ($entry->action === 'priority_changed' && $value !== null) {
            return __('tickets.priorities.'.$value);
        }

        return $value ?? '—';
    };
@endphp
<div class="history-row small">
    <span class="history-icon" aria-hidden="true">{{ $known ? $kind['icon'] : '•' }}</span>
    <span class="history-text">
        <strong>{{ $known ? $kind['label'] : str_replace('_', ' ', $entry->action) }}</strong>
        @if ($entry->action === 'field_changed' && $entry->field)<em>{{ $entry->field }}</em>@endif
        @if (in_array($entry->action, ['replied', 'forwarded'], true))
            {{ $entry->new_value }}
        @elseif ($entry->old_value !== null || $entry->new_value !== null)
            <span class="history-change">{{ $show($entry->old_value) }} <span aria-hidden="true">→</span><span class="sr-only">{{ __('tickets.history_to') }}</span> {{ $show($entry->new_value) }}</span>
        @endif
        <span class="history-meta muted">{{ \App\Support\LocalTime::format($entry->created_at) }} · {{ $entry->user?->name ?? __('tickets.history_system') }}</span>
    </span>
</div>
