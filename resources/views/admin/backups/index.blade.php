@extends('admin.layout')

@section('title', __('admin.nav.backups'))

@section('admin')
    <div class="page-head">
        <h1>{{ __('admin.nav.backups') }}</h1>
        <form method="POST" action="{{ route('admin.backups.store') }}" class="inline">
            @csrf
            <button class="btn" type="submit">{{ __('admin.backups.create') }}</button>
        </form>
    </div>
    <p class="muted">{{ __('admin.backups.intro') }}</p>
    @foreach (['backup', 'confirm', 'password'] as $field)
        @error($field)<div class="alert alert-error">{{ $message }}</div>@enderror
    @endforeach

    @unless ($passphraseSet)
        <div class="alert alert-error small">{{ $sodium ? __('admin.backups.no_passphrase') : __('admin.backups.no_sodium') }}</div>
    @endunless

    @forelse ($backups as $backup)
        @php($m = $backup['manifest'])
        @php($name = $backup['name'])
        <section class="card list-card">
            <div class="list-card-head">
                <div>
                    <strong>{{ $name }}</strong>
                    <div class="muted small">
                        {{ \App\Support\LocalTime::format(\Illuminate\Support\Carbon::createFromTimestamp($backup['created'])) }}
                        · {{ number_format($backup['size'] / 1048576, 2) }} MB
                        @if ($m)
                            · {{ trans_choice('admin.backups.rows', array_sum($m['tables']), ['count' => number_format(array_sum($m['tables']))]) }}
                            · {{ trans_choice('admin.backups.files', $m['files'], ['count' => $m['files']]) }}
                            · {{ $m['env'] ? __('admin.backups.with_env') : __('admin.backups.without_env') }}
                            @if (($m['key_fingerprint'] ?? null) !== \App\Backup\BackupManager::keyFingerprint())
                                · <span class="danger">{{ __('admin.backups.other_key') }}</span>
                            @endif
                        @else
                            · <span class="danger">{{ __('admin.backups.unreadable') }}</span>
                        @endif
                    </div>
                </div>
                <form method="POST" action="{{ route('admin.backups.destroy', $name) }}" class="inline" data-confirm="{{ __('admin.backups.confirm_delete') }}">
                    @csrf @method('DELETE')
                    <button class="btn-link danger" type="submit">{{ __('admin.delete') }}</button>
                </form>
            </div>

            <details class="backup-actions" @if ($errors->has("download-{$name}") || $errors->has("restore-{$name}")) open @endif>
                <summary>{{ __('admin.backups.download_or_restore') }}</summary>

                <form method="POST" action="{{ route('admin.backups.download', $name) }}" class="inline-form">
                    @csrf
                    <input type="password" name="password" required autocomplete="current-password" placeholder="{{ __('admin.backups.your_password') }}" aria-label="{{ __('admin.backups.your_password') }}">
                    <button class="btn btn-secondary" type="submit">{{ __('admin.backups.download') }}</button>
                </form>
                @error("download-{$name}")<div class="error">{{ $message }}</div>@enderror

                @if ($m)
                    <form method="POST" action="{{ route('admin.backups.restore', $name) }}" class="restore-form" data-confirm="{{ __('admin.backups.confirm_restore') }}">
                        @csrf
                        <p class="small danger">{{ __('admin.backups.restore_warning') }}</p>
                        <div class="grid-2">
                            <div class="field">
                                <label for="pw-{{ $loop->index }}">{{ __('admin.backups.your_password') }}</label>
                                <input id="pw-{{ $loop->index }}" type="password" name="password" required autocomplete="current-password">
                            </div>
                            <div class="field">
                                <label for="confirm-{{ $loop->index }}">{{ __('admin.backups.type_restore') }}</label>
                                <input id="confirm-{{ $loop->index }}" type="text" name="confirm" required pattern="RESTORE" autocomplete="off">
                            </div>
                        </div>
                        @if ($m['env'])
                            <input type="hidden" name="with_env" value="0">
                            <label class="check">
                                <input type="checkbox" name="with_env" value="1">
                                <span>{{ __('admin.backups.restore_env') }}<br><span class="muted small">{{ __('admin.backups.restore_env_hint') }}</span></span>
                            </label>
                            <div class="field">
                                <label for="pp-{{ $loop->index }}">{{ __('admin.backups.passphrase') }}</label>
                                <input id="pp-{{ $loop->index }}" type="password" name="passphrase" autocomplete="off">
                            </div>
                        @endif
                        @error("restore-{$name}")<div class="alert alert-error">{{ $message }}</div>@enderror
                        <div class="actions"><button class="btn btn-danger" type="submit">{{ __('admin.backups.restore') }}</button></div>
                    </form>
                @endif
            </details>
        </section>
    @empty
        <p class="card muted">{{ __('admin.backups.none') }}</p>
    @endforelse

    <div class="dash-grid">
        <form method="POST" action="{{ route('admin.backups.settings') }}" class="card">
            @csrf @method('PUT')
            <h2>{{ __('admin.backups.schedule') }}</h2>
            <x-form.checkbox name="backup_enabled" :label="__('admin.backups.enabled')" :checked="$settings['backup_enabled']" />
            <div class="grid-2">
                <x-form.input name="backup_time" type="time" :label="__('admin.backups.time')" :value="$settings['backup_time']" :hint="__('admin.backups.time_hint', ['tz' => \App\Support\LocalTime::tz()])" />
                <x-form.input name="backup_keep" type="number" min="1" max="365" :label="__('admin.backups.keep')" :value="$settings['backup_keep']" />
            </div>
            <p class="muted small">{{ __('admin.backups.folder', ['dir' => $dir]) }}</p>
            <div class="actions"><button class="btn" type="submit">{{ __('admin.save') }}</button></div>
        </form>

        <form method="POST" action="{{ route('admin.backups.upload') }}" enctype="multipart/form-data" class="card">
            @csrf
            <h2>{{ __('admin.backups.upload_title') }}</h2>
            <x-form.input name="backup" type="file" :label="__('admin.backups.upload_file')" accept=".zip,application/zip" required
                          :hint="__('admin.backups.upload_hint', ['mb' => $uploadLimit])" />
            <div class="actions"><button class="btn btn-secondary" type="submit">{{ __('admin.backups.upload') }}</button></div>
        </form>
    </div>
@endsection
