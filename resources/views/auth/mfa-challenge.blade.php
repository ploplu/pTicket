@extends('layouts.base')

@section('title', __('account.mfa_title'))
@section('container-class', 'container-auth')

@section('content')
    <form class="card" method="POST" action="{{ route('mfa.verify') }}">
        @csrf
        <h1>{{ __('account.mfa_title') }}</h1>
        <p class="muted">{{ $method === 'email' ? __('account.mfa_email_prompt') : __('account.mfa_totp_prompt') }}</p>

        <div class="field">
            <label for="code">{{ __('account.mfa_code') }}</label>
            <input type="text" id="code" name="code" class="code-input" inputmode="numeric" pattern="[0-9 ]*" maxlength="10"
                   autocomplete="one-time-code" required autofocus>
            @error('code')<div class="error">{{ $message }}</div>@enderror
        </div>

        <div class="actions">
            <button class="btn" type="submit">{{ __('account.mfa_verify') }}</button>
        </div>
    </form>

    @if ($method === 'email')
        <form method="POST" action="{{ route('mfa.resend') }}" class="center">
            @csrf
            <button type="submit" class="btn-link">{{ __('account.mfa_resend') }}</button>
        </form>
    @endif

    <p class="center small"><a href="{{ route('login') }}">{{ __('account.back_to_login') }}</a></p>
@endsection
