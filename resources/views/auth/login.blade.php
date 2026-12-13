@extends('layouts.base')

@section('title', __('account.sign_in'))
@section('container-class', 'container-auth')

@section('content')
    <form class="card" method="POST" action="{{ route('login.store') }}">
        @csrf
        <h1>{{ __('account.sign_in') }}</h1>

        @if ($password)
            <div class="field">
                <label for="email">{{ $directory ? __('account.email_or_username') : __('account.email') }}</label>
                <input type="{{ $directory ? 'text' : 'email' }}" id="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username">
                @error('email')<div class="error">{{ $message }}</div>@enderror
            </div>

            <div class="field">
                <label for="password">{{ __('account.password') }}</label>
                <input type="password" id="password" name="password" required autocomplete="current-password">
            </div>

            <label class="check">
                <input type="checkbox" name="remember" value="1" @checked(old('remember'))>
                <span>{{ __('account.remember') }}</span>
            </label>

            @include('partials.captcha', ['captchaForm' => 'login'])

            <div class="actions actions-split">
                <a href="{{ route('password.request') }}" class="small">{{ __('account.forgot') }}</a>
                <button class="btn" type="submit">{{ __('account.sign_in') }}</button>
            </div>
        @endif

        @if ($microsoft)
            @if ($password)
                <p class="login-or muted small">{{ __('account.or') }}</p>
            @else
                @error('email')<div class="error">{{ $message }}</div>@enderror
            @endif
            <a class="btn btn-secondary btn-block btn-microsoft" href="{{ route('login.microsoft') }}">
                <svg width="16" height="16" viewBox="0 0 21 21" aria-hidden="true"><rect x="1" y="1" width="9" height="9" fill="#f25022"/><rect x="11" y="1" width="9" height="9" fill="#7fba00"/><rect x="1" y="11" width="9" height="9" fill="#00a4ef"/><rect x="11" y="11" width="9" height="9" fill="#ffb900"/></svg>
                {{ __('account.microsoft_sign_in') }}
            </a>
        @endif
    </form>
@endsection
