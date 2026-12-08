@extends('admin.layout')

@section('title', __('admin.nav.groups'))

@section('admin')
    <div class="page-head">
        <h1>{{ __('admin.nav.groups') }}</h1>
        <a class="btn" href="{{ route('admin.groups.create') }}">{{ __('admin.add') }}</a>
    </div>
    <p class="muted">{{ __('admin.groups.intro') }}</p>

    <div class="table-wrap">
        <table class="admin-table">
            <thead><tr><th>{{ __('admin.name') }}</th><th>{{ __('admin.groups.members') }}</th><th>{{ __('admin.groups.queues') }}</th><th></th></tr></thead>
            <tbody>
                @forelse ($groups as $group)
                    <tr>
                        <td>{{ $group->icon }} {{ $group->name }}</td>
                        <td>{{ $group->users->pluck('name')->join(', ') ?: '–' }}</td>
                        <td>
                            @foreach ($group->queues as $queue)
                                {{ $queue->name }}@if ($queue->pivot->receives_alerts) <span title="{{ __('admin.groups.alerts') }}">🔔</span>@endif{{ $loop->last ? '' : ',' }}
                            @endforeach
                        </td>
                        <td class="row-actions">
                            <a href="{{ route('admin.groups.edit', $group) }}">{{ __('admin.edit') }}</a>
                            <form method="POST" action="{{ route('admin.groups.destroy', $group) }}" class="inline" data-confirm="{{ __('admin.groups.confirm_delete') }}">
                                @csrf @method('DELETE')
                                <button class="btn-link danger" type="submit">{{ __('admin.delete') }}</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="muted">{{ __('admin.none_yet') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
