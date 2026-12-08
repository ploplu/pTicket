@extends('layouts.base')

@section('title', __('account.security'))
@section('container-class', 'container-narrow')

@section('content')
    @include('account._tabs')
    <h1>{{ __('account.security') }}</h1>

    @if ($user->usesDirectory())
        <section class="card">
            <h2>{{ __('account.change_password') }}</h2>
            <p class="muted">{{ __('account.directory_password') }}</p>
        </section>
    @else
    <form class="card" method="POST" action="{{ route('account.security.password') }}">
        @csrf
        @method('PUT')
        <h2>{{ __('account.change_password') }}</h2>

        <div class="field">
            <label for="current_password">{{ __('account.current_password') }}</label>
            <input type="password" id="current_password" name="current_password" required autocomplete="current-password">
            @error('current_password', 'password')<div class="error">{{ $message }}</div>@enderror
        </div>
        <div class="grid-2">
            <div class="field">
                <label for="password">{{ __('account.new_password') }}</label>
                <input type="password" id="password" name="password" required autocomplete="new-password">
                <div class="hint">{{ __('account.password_rules') }}</div>
                @error('password', 'password')<div class="error">{{ $message }}</div>@enderror
            </div>
            <div class="field">
                <label for="password_confirmation">{{ __('account.confirm_password') }}</label>
                <input type="password" id="password_confirmation" name="password_confirmation" required autocomplete="new-password">
            </div>
        </div>
        <div class="actions"><button class="btn" type="submit">{{ __('account.save') }}</button></div>
    </form>
    @endif

    <section class="card">
        <h2>{{ __('account.mfa_status') }}</h2>

        @if (! $user->mfa_enabled)
            <p class="muted">{{ __('account.mfa_off') }}</p>
        @else
            <p><strong>{{ __('account.mfa_method_'.($user->mfa_method ?? 'totp')) }}</strong></p>
            <p class="small muted">
                {{ $user->mfa_remember_days > 0 ? __('account.mfa_remember', ['days' => $user->mfa_remember_days]) : __('account.mfa_remember_never') }}
            </p>

            <form method="POST" action="{{ route('account.security.mfa') }}" class="inline-form">
                @csrf
                @method('DELETE')
                <label for="mfa_current_password" class="sr-only">{{ __('account.current_password') }}</label>
                <input type="password" id="mfa_current_password" name="current_password" required autocomplete="current-password" placeholder="{{ __('account.current_password') }}">
                <button class="btn btn-secondary" type="submit">{{ __('account.mfa_reset_button') }}</button>
            </form>
            @error('current_password', 'mfa')<div class="error">{{ $message }}</div>@enderror
            <p class="hint">{{ __('account.mfa_reset_help') }}</p>
        @endif
    </section>

    <section class="card">
        <h2>{{ __('account.devices') }}</h2>

        @forelse ($devices as $device)
            <div class="list-row">
                <span>{{ \Illuminate\Support\Str::limit($device->user_agent, 70) }}<br>
                    <span class="small muted">{{ $device->ip_address }} · {{ __('account.device_last_used', ['time' => $device->last_used_at?->diffForHumans()]) }} · {{ __('account.device_expires', ['date' => $device->expires_at->toDateString()]) }}</span>
                </span>
            </div>
        @empty
            <p class="muted">{{ __('account.devices_none') }}</p>
        @endforelse

        @if ($devices->isNotEmpty())
            <form method="POST" action="{{ route('account.security.devices') }}" class="actions">
                @csrf
                @method('DELETE')
                <button class="btn btn-secondary" type="submit">{{ __('account.devices_forget') }}</button>
            </form>
        @endif
    </section>

    @if ($addonVersion || $addonKeys->isNotEmpty())
        <section class="card">
            <h2>{{ __('account.addon') }}</h2>
            <p>{{ __('account.addon_intro') }}</p>

            @forelse ($addonKeys as $key)
                <div class="list-row list-row-split">
                    <span>{{ $key->name }}<br>
                        <span class="small muted">{{ __('account.addon_since', ['time' => $key->created_at->diffForHumans()]) }}@if ($key->last_used_at) · {{ __('account.addon_last_used', ['time' => $key->last_used_at->diffForHumans()]) }}@endif</span>
                    </span>
                    <form method="POST" action="{{ route('account.security.addon', $key) }}" class="inline">
                        @csrf
                        @method('DELETE')
                        <button class="btn-link danger" type="submit">{{ __('account.addon_sign_out') }}</button>
                    </form>
                </div>
            @empty
                <p class="muted">{{ __('account.addon_none') }}</p>
            @endforelse

            @if ($addonVersion)
                <p class="small muted">{{ __('account.addon_install') }}</p>
                <div class="actions"><a class="btn btn-secondary" href="{{ route('thunderbird.download') }}">{{ __('account.addon_download', ['version' => $addonVersion]) }}</a></div>
            @endif
        </section>
    @endif
@endsection
