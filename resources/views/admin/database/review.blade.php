@extends('admin.layout')

@section('title', __('admin.database.move_title'))

@section('admin')
    <h1>{{ __('admin.database.move_title') }}</h1>

    <section class="card">
        <ol class="steps">
            <li class="done">{{ __('admin.database.step_target') }}</li>
            <li class="current">{{ __('admin.database.step_check') }}</li>
            <li>{{ __('admin.database.step_move') }}</li>
        </ol>

        @error('move')<div class="alert alert-error">{{ $message }}</div>@enderror

        <div class="grid-2">
            <div>
                <h2>{{ __('admin.database.from') }}</h2>
                @include('admin.database._facts', ['db' => $current])
            </div>
            <div>
                <h2>{{ __('admin.database.to') }}</h2>
                <p><code>{{ $info['location'] }}</code></p>
                <p class="success">✔ {{ __('admin.database.target_ok') }}</p>
                @if ($info['tables'])
                    <div class="alert alert-error">{{ __('admin.database.target_has_tables', ['count' => $info['tables']]) }}</div>
                @else
                    <p class="muted">{{ __('admin.database.target_empty') }}</p>
                @endif
            </div>
        </div>

        @if ($current['pending'])
            <div class="alert alert-error">
                {{ __('admin.database.pending_first', ['count' => count($current['pending'])]) }}
                <a href="{{ route('admin.database.index') }}">{{ __('admin.database.run_migrations') }}</a>
            </div>
        @else
            <h2>{{ __('admin.database.what_happens') }}</h2>
            <ul>
                <li>{{ __('admin.database.happens_maintenance') }}</li>
                <li>{{ __('admin.database.happens_copy') }}</li>
                <li>{{ __('admin.database.happens_env') }}</li>
                <li>{{ __('admin.database.happens_signout') }}</li>
                <li>{{ __('admin.database.happens_keep') }}</li>
            </ul>
            <p class="muted small">{{ __('admin.database.backup_first') }} <a href="{{ route('admin.backups.index') }}">{{ __('admin.nav.backups') }}</a></p>

            <form method="POST" action="{{ route('admin.database.move') }}">
                @csrf
                @if ($info['tables'])
                    <x-form.checkbox name="replace" :label="__('admin.database.replace', ['count' => $info['tables']])" required />
                @endif
                <div class="grid-2">
                    <x-form.input name="confirm" :label="__('admin.database.type_move')" autocomplete="off" required pattern="MOVE" />
                    <x-form.input name="password" type="password" :label="__('admin.backups.your_password')" autocomplete="current-password" required />
                </div>
                <div class="actions actions-split">
                    <a href="{{ route('admin.database.index') }}">← {{ __('admin.database.change_target') }}</a>
                    <button class="btn btn-danger" type="submit">{{ __('admin.database.move_now') }}</button>
                </div>
            </form>
        @endif
    </section>
@endsection
