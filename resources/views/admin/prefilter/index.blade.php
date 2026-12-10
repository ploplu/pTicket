@extends('admin.layout')

@section('title', __('admin.nav.prefilter'))

@section('admin')
    <div class="page-head">
        <h1>{{ __('admin.nav.prefilter') }}</h1>
        <span class="row-actions">
            <a class="btn btn-secondary" href="{{ route('admin.prefilter.test') }}">{{ __('admin.prefilter.test') }}</a>
            <a class="btn" href="{{ route('admin.prefilter.create') }}">{{ __('admin.add') }}</a>
        </span>
    </div>
    <p class="muted">{{ __('admin.prefilter.intro') }}</p>

    @if ($rules->count() > 1)
        <p class="muted small" data-sortable-hint hidden>{{ __('admin.prefilter.dnd_hint') }}</p>
    @endif
    <div class="alert alert-error" data-sortable-error role="alert" hidden></div>

    <div class="table-wrap">
        <table class="admin-table">
            <thead><tr>
                <th class="num">#</th><th>{{ __('admin.name') }}</th><th>{{ __('admin.prefilter.condition') }}</th>
                <th>{{ __('admin.prefilter.action') }}</th><th>{{ __('admin.prefilter.account') }}</th><th></th>
            </tr></thead>
            <tbody data-sortable data-move-url="{{ route('admin.prefilter.move', ['rule' => '__ID__']) }}">
                @forelse ($rules as $rule)
                    <tr @class(['inactive' => ! $rule->active]) data-sort-id="{{ $rule->id }}">
                        <td class="num">
                            {{-- Shown by app.js only; the arrow buttons work without it. --}}
                            <button type="button" class="queue-handle" data-sort-handle hidden
                                    title="{{ __('admin.prefilter.drag_hint') }}" aria-label="{{ __('admin.prefilter.drag_label', ['name' => $rule->name]) }}">⠿</button>
                            {{ $loop->iteration }}
                        </td>
                        <td>{{ $rule->name }}@unless ($rule->active) <span class="muted small">({{ __('admin.inactive') }})</span>@endunless</td>
                        <td class="small">
                            @foreach ($rule->conditionList() as $condition)
                                <div>
                                    @unless ($loop->first)<span class="muted">{{ $rule->match_all ? __('admin.prefilter.and') : __('admin.prefilter.or') }}</span>@endunless
                                    {{ __('admin.prefilter.fields.'.($condition['field'] ?? 'sender')) }}@if (! empty($condition['header'])) <code>{{ $condition['header'] }}</code>@endif
                                    {{ __('admin.prefilter.types.'.($condition['type'] ?? 'exact')) }} <code>{{ $condition['pattern'] ?? '' }}</code>
                                </div>
                            @endforeach
                        </td>
                        <td class="small">
                            @foreach ($rule->actionList() as $action)
                                <div>
                                    @switch ($action['type'] ?? null)
                                        @case('queue') → {{ $queueNames[$action['queue_id'] ?? 0] ?? '?' }} @break
                                        @case('trash') {{ __('admin.prefilter.actions.trash') }} @break
                                        @case('classify') {{ __('admin.prefilter.actions.classify') }}: {{ __('admin.classifications.'.($action['classification'] ?? '')) }} @break
                                        @case('tag') <span class="tag-list">@foreach ((array) ($action['tags'] ?? []) as $name)<span class="tag">{{ $name }}</span>@endforeach</span> @break
                                    @endswitch
                                </div>
                            @endforeach
                            @unless ($rule->stop_processing)<div class="muted">{{ __('admin.prefilter.continues') }}</div>@endunless
                        </td>
                        <td class="small">{{ $rule->mail_account_id ? $accounts[$rule->mail_account_id] ?? '?' : __('admin.prefilter.all_accounts') }}</td>
                        <td class="row-actions">
                            <form method="POST" action="{{ route('admin.prefilter.move', $rule) }}" class="inline">
                                @csrf
                                <button class="btn-link" name="direction" value="up" type="submit" @disabled($loop->first) title="{{ __('admin.move_up') }}" aria-label="{{ __('admin.move_up') }}">↑</button>
                                <button class="btn-link" name="direction" value="down" type="submit" @disabled($loop->last) title="{{ __('admin.move_down') }}" aria-label="{{ __('admin.move_down') }}">↓</button>
                            </form>
                            <a href="{{ route('admin.prefilter.edit', $rule) }}">{{ __('admin.edit') }}</a>
                            <form method="POST" action="{{ route('admin.prefilter.destroy', $rule) }}" class="inline" data-confirm="{{ __('admin.confirm_delete') }}">
                                @csrf @method('DELETE')
                                <button class="btn-link danger" type="submit">{{ __('admin.delete') }}</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="muted">{{ __('admin.prefilter.none') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
