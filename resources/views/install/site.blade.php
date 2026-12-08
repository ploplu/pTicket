@extends('layouts.base')

@section('title', __('install.title'))
@section('container-class', 'container-narrow')

@section('content')
    <h1>{{ __('install.title') }}</h1>
    @include('install._steps', ['current' => 'site'])

    <form class="card" method="POST" action="{{ route('install.site.store') }}" enctype="multipart/form-data">
        @csrf
        <p class="muted">{{ __('install.site_intro') }}</p>

        @error('install')<div class="alert alert-error">{{ $message }}</div>@enderror

        <fieldset>
            <legend>{{ __('install.branding') }}</legend>
            <div class="field">
                <label for="app_name">{{ __('install.app_name') }}</label>
                <input type="text" id="app_name" name="app_name" value="{{ old('app_name', 'Helpdesk') }}" required maxlength="60">
                @error('app_name')<div class="error">{{ $message }}</div>@enderror
            </div>
            <div class="field">
                <label for="app_url">{{ __('install.app_url') }}</label>
                <input type="url" id="app_url" name="app_url" value="{{ old('app_url', $appUrl) }}" required>
                @error('app_url')<div class="error">{{ $message }}</div>@enderror
            </div>
            <div class="field">
                <label for="timezone">{{ __('install.timezone') }}</label>
                <select id="timezone" name="timezone">
                    @foreach (timezone_identifiers_list() as $tz)
                        <option value="{{ $tz }}" @selected(old('timezone', date_default_timezone_get()) === $tz)>{{ $tz }}</option>
                    @endforeach
                </select>
                <div class="hint">{{ __('install.timezone_hint') }}</div>
                @error('timezone')<div class="error">{{ $message }}</div>@enderror
            </div>
            <div class="field">
                <label for="logo">{{ __('install.logo') }}</label>
                <input type="file" id="logo" name="logo" accept="image/png,image/jpeg">
                @error('logo')<div class="error">{{ $message }}</div>@enderror
            </div>
        </fieldset>

        <fieldset>
            <legend>{{ __('install.security') }}</legend>
            @unless ($secure)
                <div class="alert alert-error small">{{ __('install.not_secure_warning') }}</div>
            @endunless
            <input type="hidden" name="force_https" value="0">
            <label class="check">
                <input type="checkbox" name="force_https" value="1" @checked(old('force_https', $secure))>
                <span>{{ __('install.force_https') }}<br><span class="muted small">{{ __('install.force_https_hint') }}</span></span>
            </label>
            <input type="hidden" name="production" value="0">
            <label class="check">
                <input type="checkbox" name="production" value="1" @checked(old('production', true))>
                <span>{{ __('install.production') }}</span>
            </label>
        </fieldset>

        <fieldset>
            <legend>{{ __('install.admin') }}</legend>
            <div class="grid-2">
                <div class="field">
                    <label for="admin_name">{{ __('install.admin_name') }}</label>
                    <input type="text" id="admin_name" name="admin_name" value="{{ old('admin_name') }}" required maxlength="100" autocomplete="name">
                    @error('admin_name')<div class="error">{{ $message }}</div>@enderror
                </div>
                <div class="field">
                    <label for="admin_email">{{ __('install.admin_email') }}</label>
                    <input type="email" id="admin_email" name="admin_email" value="{{ old('admin_email') }}" required autocomplete="email">
                    @error('admin_email')<div class="error">{{ $message }}</div>@enderror
                </div>
                <div class="field">
                    <label for="admin_password">{{ __('install.admin_password') }}</label>
                    <input type="password" id="admin_password" name="admin_password" required autocomplete="new-password">
                    <div class="hint">{{ __('install.admin_password_hint') }}</div>
                    @error('admin_password')<div class="error">{{ $message }}</div>@enderror
                </div>
                <div class="field">
                    <label for="admin_password_confirmation">{{ __('install.admin_password_confirmation') }}</label>
                    <input type="password" id="admin_password_confirmation" name="admin_password_confirmation" required autocomplete="new-password">
                </div>
            </div>
        </fieldset>

        <div class="actions">
            <a class="btn btn-secondary" href="{{ route('install.database') }}">{{ __('install.back') }}</a>
            <button class="btn" type="submit">{{ __('install.install') }}</button>
        </div>
    </form>
@endsection
