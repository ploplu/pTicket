@extends('admin.layout')

@section('title', __('admin.nav.groups'))

@section('admin')
    <h1>{{ $group->exists ? $group->name : __('admin.groups.new') }}</h1>

    @php
        $members = array_map('intval', (array) old('members', $group->users?->pluck('id')->all() ?? []));
        $mapped = array_map('intval', (array) old('queues', $group->queues?->pluck('id')->all() ?? []));
        $alerts = array_map('intval', (array) old('alerts', $group->queues?->filter(fn ($q) => $q->pivot->receives_alerts)->pluck('id')->all() ?? []));
    @endphp

    <form method="POST" class="admin-form"
          action="{{ $group->exists ? route('admin.groups.update', $group) : route('admin.groups.store') }}">
        @csrf
        @if ($group->exists) @method('PUT') @endif

        <section class="card">
            <div class="grid-2">
                <x-form.input name="name" :label="__('admin.name')" :value="$group->name" required maxlength="80" />
                <x-form.input name="icon" :label="__('admin.icon')" :value="$group->icon" maxlength="8" :hint="__('admin.icon_hint')" />
            </div>
        </section>

        <div class="dash-grid">
            <section class="card">
                <h2>{{ __('admin.groups.members') }}</h2>
                @forelse ($staff as $user)
                    <label class="check">
                        <input type="checkbox" name="members[]" value="{{ $user->id }}" @checked(in_array($user->id, $members, true))>
                        <span>{{ $user->name }} <span class="muted small">{{ $user->email }} · {{ __('admin.user_types.'.$user->type->value) }}@unless ($user->is_active) · {{ __('admin.inactive') }}@endunless</span></span>
                    </label>
                @empty
                    <p class="muted">{{ __('admin.groups.no_staff') }}</p>
                @endforelse
                @error('members.*')<div class="error">{{ $message }}</div>@enderror
            </section>

            <section class="card">
                <h2>{{ __('admin.groups.queues') }}</h2>
                <p class="muted small">{{ __('admin.groups.queues_hint') }}</p>
                <table class="admin-table compact">
                    <thead><tr><th>{{ __('admin.groups.queue') }}</th><th class="num">{{ __('admin.groups.access') }}</th><th class="num">{{ __('admin.groups.alerts') }}</th></tr></thead>
                    <tbody>
                        @foreach ($queues as $queue)
                            <tr>
                                <td class="depth-{{ min($queue->depth, 4) }}">{{ $queue->name }}</td>
                                <td class="num"><input type="checkbox" name="queues[]" value="{{ $queue->id }}" aria-label="{{ __('admin.groups.access') }}: {{ $queue->name }}" @checked(in_array($queue->id, $mapped, true))></td>
                                <td class="num"><input type="checkbox" name="alerts[]" value="{{ $queue->id }}" aria-label="{{ __('admin.groups.alerts') }}: {{ $queue->name }}" @checked(in_array($queue->id, $alerts, true))></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </section>
        </div>

        <div class="actions">
            <a class="btn btn-secondary" href="{{ route('admin.groups.index') }}">{{ __('admin.cancel') }}</a>
            <button class="btn" type="submit">{{ __('admin.save') }}</button>
        </div>
    </form>
@endsection
