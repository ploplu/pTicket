@extends('layouts.base')

@section('title', __('account.appearance'))

@section('content')
    @include('account._tabs')
    <h1>{{ __('account.appearance') }}</h1>
    <p class="muted">{{ __('account.theme_intro') }}</p>

    <form method="POST" action="{{ route('account.appearance.update') }}">
        @csrf @method('PUT')

        <fieldset>
            <legend class="sr-only">{{ __('account.theme') }}</legend>
            <div class="theme-grid">
                <label class="card theme-card theme-choice">
                    @if ($default)@include('admin.themes._preview', ['theme' => $default])@endif
                    <span class="theme-card-body">
                        <input type="radio" name="theme_id" value="" @checked($current === null)>
                        <strong>{{ __('account.theme_default', ['name' => $default?->name]) }}</strong>
                        <span class="muted small">{{ __('account.theme_default_hint') }}</span>
                    </span>
                </label>
                @foreach ($themes as $theme)
                    <label class="card theme-card theme-choice">
                        @include('admin.themes._preview', ['theme' => $theme])
                        <span class="theme-card-body">
                            <input type="radio" name="theme_id" value="{{ $theme->id }}" @checked($current === $theme->id)>
                            <strong>{{ $theme->name }}</strong>
                        </span>
                    </label>
                @endforeach
            </div>
        </fieldset>
        @error('theme_id')<div class="error">{{ $message }}</div>@enderror

        @if ($locales)
            <section class="card account-language">
                <h2>{{ __('account.language') }}</h2>
                <p class="muted small">{{ __('account.language_intro') }}</p>
                <div class="field">
                    <label for="locale">{{ __('account.language') }}</label>
                    <select id="locale" name="locale">
                        <option value="">{{ __('account.language_auto') }}</option>
                        @foreach ($locales as $code => $name)
                            <option value="{{ $code }}" lang="{{ str_replace('_', '-', $code) }}" @selected($locale === $code)>{{ $name }}</option>
                        @endforeach
                    </select>
                    @error('locale')<div class="error">{{ $message }}</div>@enderror
                </div>
            </section>
        @endif

        <div class="actions"><button class="btn" type="submit">{{ __('account.save') }}</button></div>
    </form>
@endsection
