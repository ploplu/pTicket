@extends('layouts.base')

@section('title', __('account.reset_title'))
@section('container-class', 'container-auth')

@section('content')
    <form class="card" method="POST" action="{{ route('password.email') }}">
        @csrf
        <h1>{{ __('account.reset_title') }}</h1>
        <p class="muted">{{ __('account.reset_intro') }}</p>

        <div class="field">
            <label for="email">{{ __('account.email') }}</label>
            <input type="email" id="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username">
            @error('email')<div class="error">{{ $message }}</div>@enderror
        </div>

        @include('partials.captcha', ['captchaForm' => 'password'])

        <div class="actions actions-split">
            <a href="{{ route('login') }}" class="small">{{ __('account.back_to_login') }}</a>
            <button class="btn" type="submit">{{ __('account.reset_send') }}</button>
        </div>
    </form>
@endsection
