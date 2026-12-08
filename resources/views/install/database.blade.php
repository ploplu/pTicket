@extends('layouts.base')

@section('title', __('install.title'))
@section('container-class', 'container-narrow')

@section('content')
    <h1>{{ __('install.title') }}</h1>
    @include('install._steps', ['current' => 'database'])

    <form class="card" method="POST" action="{{ route('install.database.store') }}" id="db-form">
        @csrf
        <p class="muted">{{ __('install.database_intro') }}</p>

        @error('driver')<div class="alert alert-error">{{ $message }}</div>@enderror

        <div class="field">
            <label for="driver">{{ __('install.driver') }}</label>
            <select id="driver" name="driver">
                <option value="sqlite" @selected(old('driver', $db['driver']) === 'sqlite')>SQLite</option>
                <option value="mysql" @selected(old('driver', $db['driver']) === 'mysql')>MySQL / MariaDB</option>
            </select>
        </div>

        <div data-driver="sqlite">
            <div class="field">
                <label for="path">{{ __('install.sqlite_path') }}</label>
                <input type="text" id="path" name="path" value="{{ old('path', $db['path'] ?? '') }}">
                <div class="hint">{{ __('install.sqlite_hint') }}</div>
                @error('path')<div class="error">{{ $message }}</div>@enderror
            </div>
        </div>

        <div data-driver="mysql">
            <div class="grid-2">
                <div class="field">
                    <label for="host">{{ __('install.host') }}</label>
                    <input type="text" id="host" name="host" value="{{ old('host', $db['host']) }}">
                    @error('host')<div class="error">{{ $message }}</div>@enderror
                </div>
                <div class="field">
                    <label for="port">{{ __('install.port') }}</label>
                    <input type="number" id="port" name="port" value="{{ old('port', $db['port']) }}">
                    @error('port')<div class="error">{{ $message }}</div>@enderror
                </div>
            </div>
            <div class="field">
                <label for="database">{{ __('install.database') }}</label>
                <input type="text" id="database" name="database" value="{{ old('database', $db['database']) }}">
                @error('database')<div class="error">{{ $message }}</div>@enderror
            </div>
            <div class="grid-2">
                <div class="field">
                    <label for="username">{{ __('install.username') }}</label>
                    <input type="text" id="username" name="username" value="{{ old('username', $db['username']) }}" autocomplete="off">
                    @error('username')<div class="error">{{ $message }}</div>@enderror
                </div>
                <div class="field">
                    <label for="password">{{ __('install.password') }}</label>
                    <input type="password" id="password" name="password" autocomplete="new-password">
                </div>
            </div>
        </div>

        <div class="actions">
            <a class="btn btn-secondary" href="{{ route('install.welcome') }}">{{ __('install.back') }}</a>
            <button class="btn" type="submit">{{ __('install.test_and_continue') }}</button>
        </div>
    </form>
@endsection

@push('scripts')
    <script src="{{ asset('js/install.js') }}" defer></script>
@endpush
