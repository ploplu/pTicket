@extends('admin.layout')

@section('title', __('admin.nav.database'))

@section('admin')
    <h1>{{ __('admin.nav.database') }}</h1>

    <section class="card">
        <h2>{{ __('admin.database.current') }}</h2>
        @include('admin.database._facts', ['db' => $current])

        <h3>{{ __('admin.database.schema') }}</h3>
        @if ($current['pending'])
            <div class="alert alert-error">
                {{ trans_choice('admin.database.pending', count($current['pending']), ['count' => count($current['pending'])]) }}
                <ul class="plain-list small">
                    @foreach ($current['pending'] as $migration)<li><code>{{ $migration }}</code></li>@endforeach
                </ul>
            </div>
            <p class="muted small">{{ __('admin.database.pending_hint') }}</p>
            <form method="POST" action="{{ route('admin.database.migrate') }}" data-confirm="{{ __('admin.database.migrate_confirm') }}">
                @csrf
                <button class="btn" type="submit">{{ __('admin.database.run_migrations') }}</button>
            </form>
        @else
            <p>✔ {{ __('admin.database.up_to_date') }}</p>
        @endif
        @if (session('migrate_output'))
            <pre class="output">{{ session('migrate_output') }}</pre>
        @endif
    </section>

    <section class="card">
        <h2>{{ __('admin.database.move_title') }}</h2>
        <ol class="steps">
            <li class="current">{{ __('admin.database.step_target') }}</li>
            <li>{{ __('admin.database.step_check') }}</li>
            <li>{{ __('admin.database.step_move') }}</li>
        </ol>
        <p class="muted">{{ __('admin.database.move_intro') }}</p>

        @error('target')<div class="alert alert-error">{{ $message }}</div>@enderror

        <form method="POST" action="{{ route('admin.database.check') }}">
            @csrf
            <x-form.select name="driver" :label="__('admin.database.driver')" :value="$target['driver'] ?? ($current['driver'] === 'sqlite' ? 'mysql' : 'sqlite')"
                           :options="['sqlite' => 'SQLite', 'mysql' => 'MySQL / MariaDB']" />

            <div data-show-when="driver=sqlite">
                <x-form.input name="path" :label="__('admin.database.path')" :value="$target['path'] ?? ''"
                              :placeholder="database_path('database.sqlite')" :hint="__('admin.database.path_hint')" />
            </div>

            <div data-show-when="driver=mysql">
                <div class="grid-2">
                    <x-form.input name="host" :label="__('admin.database.host')" :value="$target['host'] ?? 'localhost'" />
                    <x-form.input name="port" type="number" :label="__('admin.database.port')" :value="$target['port'] ?? 3306" min="1" max="65535" />
                    <x-form.input name="database" :label="__('admin.database.name')" :value="$target['database'] ?? ''" :hint="__('admin.database.name_hint')" />
                    <x-form.input name="username" :label="__('admin.database.username')" :value="$target['username'] ?? ''" autocomplete="off" />
                </div>
                <x-form.input name="db_password" type="password" :label="__('admin.database.password')" autocomplete="new-password" />
            </div>

            <div class="actions">
                <button class="btn" type="submit">{{ __('admin.database.test_continue') }}</button>
            </div>
        </form>
    </section>
@endsection
