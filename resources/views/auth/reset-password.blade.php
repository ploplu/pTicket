@extends('layouts.base')

@section('title', __('account.reset_title'))
@section('container-class', 'container-auth')

@section('content')
    <form class="card" method="POST" action="{{ route('password.update') }}">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <h1>{{ __('account.reset_title') }}</h1>

        <div class="field">
            <label for="email">{{ __('account.email') }}</label>
            <input type="email" id="email" name="email" value="{{ old('email', $email) }}" required autocomplete="username">
            @error('email')<div class="error">{{ $message }}</div>@enderror
        </div>

        <div class="field">
            <label for="password">{{ __('account.new_password') }}</label>
            <input type="password" id="password" name="password" required autocomplete="new-password">
            <div class="hint">{{ __('account.password_rules') }}</div>
            @error('password')<div class="error">{{ $message }}</div>@enderror
        </div>

        <div class="field">
            <label for="password_confirmation">{{ __('account.confirm_password') }}</label>
            <input type="password" id="password_confirmation" name="password_confirmation" required autocomplete="new-password">
        </div>

        <div class="actions">
            <button class="btn" type="submit">{{ __('account.reset_submit') }}</button>
        </div>
    </form>
@endsection
