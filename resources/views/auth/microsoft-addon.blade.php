@extends('layouts.base')

@section('title', __('account.microsoft_addon_title'))
@section('container-class', 'container-auth')

@section('content')
    <div class="card">
        <h1>{{ __('account.microsoft_addon_title') }}</h1>

        @if (! $pending)
            <div class="alert alert-error">{{ __('account.microsoft_addon_expired') }}</div>
        @else
            <p>{{ __('account.microsoft_addon_text', ['device' => $pending['device'] ? ' ('.$pending['device'].')' : '']) }}</p>
            <p>{{ __('account.microsoft_addon_check') }}</p>
            <p class="check-number">{{ $pending['check'] }}</p>
            <p class="muted small">{{ __('account.microsoft_addon_warning') }}</p>

            <form method="POST" action="{{ route('login.microsoft.addon.continue', $code) }}">
                @csrf
                <button class="btn btn-block" type="submit">{{ __('account.microsoft_addon_continue') }}</button>
            </form>
        @endif
    </div>
@endsection
