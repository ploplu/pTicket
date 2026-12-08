@extends('layouts.base')

@section('title', __('notifications.settings'))
@section('container-class', 'container-narrow')

@section('content')
    @include('account._tabs')
    <h1>{{ __('notifications.settings') }}</h1>

    <form class="card" method="POST" action="{{ route('account.notifications.update') }}">
        @csrf
        @method('PUT')
        <p class="muted">{{ __('notifications.settings_intro') }}</p>
        @foreach ($kinds as $kind)
            <label class="check">
                <input type="checkbox" name="mail[{{ $kind }}]" value="1" @checked($user->wantsNotificationMail($kind))>
                <span>{{ __('notifications.settings_kinds.'.$kind) }}</span>
            </label>
        @endforeach
        <div class="actions"><button class="btn" type="submit">{{ __('account.save') }}</button></div>
    </form>
@endsection
