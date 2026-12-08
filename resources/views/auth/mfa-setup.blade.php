@extends('layouts.base')

@section('title', __('account.mfa_setup_title'))
@section('container-class', 'container-narrow')

@section('content')
    <h1>{{ __('account.mfa_setup_title') }}</h1>
    <p class="muted">{{ __('account.mfa_setup_intro') }}</p>

    @error('code')<div class="alert alert-error">{{ $message }}</div>@enderror

    <section class="card">
        <h2>{{ __('account.mfa_setup_totp') }}</h2>
        <p class="small muted">{{ __('account.mfa_setup_totp_help') }}</p>

        <div class="qr">{!! $qrCode !!}</div>
        <p class="small">{{ __('account.mfa_setup_secret') }}<br><code class="secret">{{ trim(chunk_split($secret, 4, ' ')) }}</code></p>

        <form method="POST" action="{{ route('mfa.setup.totp') }}" class="inline-form">
            @csrf
            <label for="totp-code" class="sr-only">{{ __('account.mfa_code') }}</label>
            <input type="text" id="totp-code" name="code" class="code-input" inputmode="numeric" maxlength="10" autocomplete="one-time-code" required placeholder="123456">
            <button class="btn" type="submit">{{ __('account.mfa_enable') }}</button>
        </form>
    </section>

    <section class="card">
        <h2>{{ __('account.mfa_setup_email') }}</h2>
        <p class="small muted">{{ __('account.mfa_setup_email_help') }}</p>

        @if ($emailSent)
            <form method="POST" action="{{ route('mfa.setup.email') }}" class="inline-form">
                @csrf
                <label for="email-code" class="sr-only">{{ __('account.mfa_code') }}</label>
                <input type="text" id="email-code" name="code" class="code-input" inputmode="numeric" maxlength="10" autocomplete="one-time-code" required placeholder="123456">
                <button class="btn" type="submit">{{ __('account.mfa_enable') }}</button>
            </form>
        @endif

        <form method="POST" action="{{ route('mfa.setup.email.send') }}">
            @csrf
            <button type="submit" class="{{ $emailSent ? 'btn-link' : 'btn btn-secondary' }}">
                {{ $emailSent ? __('account.mfa_resend') : __('account.mfa_setup_email_send') }}
            </button>
        </form>
    </section>

    <p class="center small"><a href="{{ route('login') }}">{{ __('account.back_to_login') }}</a></p>
@endsection
