{{-- The box for one queue inside the tree (see _node). --}}
<div class="queue-card">
    <div class="queue-card-main">
        {{-- Shown by app.js only: without JavaScript the order is set in the edit form. --}}
        <button type="button" class="queue-handle" data-queue-handle hidden
                title="{{ __('admin.queues.drag_hint') }}" aria-label="{{ __('admin.queues.drag_label', ['name' => $queue->name]) }}">⠿</button>
        <a class="queue-card-name" href="{{ route('admin.queues.edit', $queue) }}">
            @if ($queue->icon)<span class="queue-icon" aria-hidden="true">{{ $queue->icon }}</span>@endif
            {{ $queue->name }}
        </a>
        @if ($queue->depth === 0)
            <span class="chip chip-muted">{{ __('admin.queues.top_badge') }}</span>
        @endif
        @if ($kids->isNotEmpty())
            <span class="chip chip-muted">{{ trans_choice('admin.queues.sub_count', $kids->count(), ['count' => $kids->count()]) }}</span>
        @endif
        @if ($queue->portal_enabled)
            <span class="chip" title="{{ __('admin.queues.portal_enabled') }}">🌐 {{ __('admin.queues.portal_badge') }}</span>
        @endif
        @if ($queue->alert_on_new)
            <span title="{{ __('admin.queues.alert_on_new') }}" aria-label="{{ __('admin.queues.alert_on_new') }}">🔔</span>
        @endif

        <span class="queue-card-count" title="{{ __('admin.queues.count_hint') }}">
            {{ $own }}@if ($totals[$queue->id] !== $own)<span class="muted"> / {{ $totals[$queue->id] }}</span>@endif
            <span class="sr-only">{{ __('admin.queues.tickets') }}</span>
        </span>
    </div>

    @if ($queue->description)
        <div class="queue-card-description small muted">{{ $queue->description }}</div>
    @endif
    <div class="queue-card-meta small">
        @foreach ($queue->groups as $group)
            <span class="chip">{{ $group->icon }} {{ $group->name }}</span>
        @endforeach
        @foreach ($inherited[$queue->id] as $entry)
            <span class="chip chip-inherited" title="{{ __('admin.queues.inherited_from', ['queue' => $entry['from']->name]) }}">↳ {{ $entry['group']->name }}</span>
        @endforeach
        @if ($queue->groups->isEmpty() && empty($inherited[$queue->id]))
            <span class="danger">{{ __('admin.queues.no_access') }}</span>
        @endif
        <span class="muted">· {{ $queue->signature?->name ?? __('admin.queues.no_signature') }}</span>
        <span class="muted">· {{ $queue->sendMailAccount?->email ?? __('admin.queues.default_sender') }}</span>
    </div>

    <div class="queue-card-actions small">
        <a href="{{ route('admin.queues.edit', $queue) }}">{{ __('admin.edit') }}</a>
        <a href="{{ route('admin.queues.create', ['parent' => $queue->id]) }}">＋ {{ __('admin.queues.add_sub') }}</a>
        <a href="{{ route('tickets.index', ['filter' => 'queue-'.$queue->id]) }}">{{ __('admin.queues.view_tickets') }}</a>
        <form method="POST" action="{{ route('admin.queues.destroy', $queue) }}" class="inline" data-confirm="{{ __('admin.queues.confirm_delete') }}">
            @csrf @method('DELETE')
            <button class="btn-link danger" type="submit">{{ __('admin.delete') }}</button>
        </form>
    </div>
</div>
