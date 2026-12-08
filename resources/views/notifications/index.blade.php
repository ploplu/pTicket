@extends('layouts.base')

@section('title', __('notifications.title'))
@section('container-class', 'container-narrow')

@section('content')
    <div class="page-head">
        <h1>🔔 {{ __('notifications.title') }}</h1>
        @if (auth()->user()->unreadNotifications()->exists())
            <form method="POST" action="{{ route('notifications.read-all') }}">
                @csrf
                <button class="btn btn-secondary btn-sm" type="submit">{{ __('notifications.read_all') }}</button>
            </form>
        @endif
    </div>
    <p class="muted small">{{ __('notifications.intro') }} <a href="{{ route('account.notifications') }}">{{ __('notifications.settings') }}</a></p>
    @error('notification')<div class="alert alert-error">{{ $message }}</div>@enderror

    @forelse ($notifications as $notification)
        @php($d = $notification->data)
        <form method="POST" action="{{ route('notifications.open', $notification->id) }}" @class(['card notification', 'notification-unread' => ! $notification->read_at])>
            @csrf
            <button type="submit" class="notification-button">
                <span class="notification-text">
                    <strong>{{ __('notifications.kinds.'.($d['kind'] ?? 'note'), ['actor' => $d['actor'] ?? '–', 'number' => $d['number'] ?? '']) }}</strong>
                    <span class="muted small">{{ $d['number'] ?? '' }} · {{ $d['subject'] ?? '' }}</span>
                    @if (! empty($d['excerpt']))<span class="small notification-excerpt">“{{ $d['excerpt'] }}”</span>@endif
                </span>
                <time class="muted small" datetime="{{ $notification->created_at->toIso8601String() }}">{{ $notification->created_at->diffForHumans() }}</time>
            </button>
        </form>
    @empty
        <p class="card muted">{{ __('notifications.none') }}</p>
    @endforelse

    {{ $notifications->links() }}
@endsection
