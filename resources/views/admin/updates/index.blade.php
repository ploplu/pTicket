@extends('admin.layout')

@section('title', __('admin.nav.updates'))

@section('admin')
    @php($status = $state['status'] ?? null)
    @php($info = $state['info'] ?? [])

    <h1>{{ \App\Support\AdminMenu::icon('updates') }} {{ __('admin.nav.updates') }}</h1>
    <p class="muted">{{ __('admin.updates.intro') }}</p>
    <p><strong>{{ __('admin.updates.installed') }}:</strong> <span data-installed-version>{{ $version }}</span></p>

    @foreach (['github', 'packages', 'start', 'step', 'password'] as $field)
        @error($field)<div class="alert alert-error">{{ $message }}</div>@enderror
    @endforeach

    @unless ($hasKey)
        <div class="alert alert-error">{{ __('admin.updates.no_key') }}</div>
    @endunless

    @if ($status === 'invalid')
        <section class="card">
            <h2>{{ __('admin.updates.invalid_title', ['name' => $state['package']]) }}</h2>
            <ul class="plain-list">
                @foreach ($state['problems'] as $problem)<li>{{ $problem }}</li>@endforeach
            </ul>
            <form method="POST" action="{{ route('admin.updates.dismiss') }}">@csrf
                <button class="btn btn-secondary" type="submit">{{ __('admin.updates.dismiss') }}</button>
            </form>
        </section>
    @elseif ($status === 'ready')
        <section class="card update-card">
            <h2>{{ __('admin.updates.ready_title', ['version' => $info['version']]) }}</h2>
            <p>
                {{ $info['from'] ? __('admin.updates.delta', ['from' => $info['from']]) : __('admin.updates.full') }} ·
                {{ __('admin.updates.summary', ['files' => number_format($info['files']), 'deleted' => number_format($info['deleted']), 'date' => $info['created_at'] ? \App\Support\LocalTime::format(\Illuminate\Support\Carbon::parse($info['created_at'])) : '–']) }}
            </p>
            @if ($info['modified'])
                <div class="alert alert-warning">
                    {{ __('admin.updates.modified') }}
                    <ul class="plain-list small">@foreach (array_slice($info['modified'], 0, 20) as $file)<li><code>{{ $file }}</code></li>@endforeach</ul>
                </div>
            @endif
            <p class="small muted">{{ __('admin.updates.steps_hint') }}</p>
            <form method="POST" action="{{ route('admin.updates.start') }}" class="inline-form">
                @csrf
                <input type="password" name="password" required autocomplete="current-password" placeholder="{{ __('admin.updates.password') }}" aria-label="{{ __('admin.updates.password') }}">
                <button class="btn" type="submit">{{ __('admin.updates.start') }}</button>
            </form>
            <form method="POST" action="{{ route('admin.updates.dismiss') }}" class="inline">@csrf
                <button class="btn-link" type="submit">{{ __('admin.updates.cancel') }}</button>
            </form>
        </section>
    @elseif ($status === 'running')
        <section class="card update-card" data-update-runner="{{ route('admin.updates.step') }}">
            <h2>{{ __('admin.updates.running_title', ['version' => $info['version']]) }}</h2>
            <p class="small muted">{{ __('admin.updates.running_hint') }}</p>
            @php($current = array_search($state['next'], \App\Release\Updater::STEPS, true))
            <ol class="update-steps">
                @foreach (\App\Release\Updater::STEPS as $i => $step)
                    <li data-step="{{ $step }}" @class(['is-done' => $i < $current, 'is-current' => $i === $current])>
                        {{ __('admin.updates.steps.'.$step) }}<span class="update-progress" data-progress>@if ($i === $current && isset($state['progress'])) {{ $state['progress'] }} %@endif</span>
                    </li>
                @endforeach
            </ol>
            <div class="alert alert-error" data-update-error hidden></div>
            <div class="update-manual" data-update-manual>
                <p class="small muted">{{ __('admin.updates.stalled') }}</p>
                <form method="POST" action="{{ route('admin.updates.step') }}" class="inline">@csrf
                    <button class="btn" type="submit">{{ __('admin.updates.continue') }}</button>
                </form>
                <form method="POST" action="{{ route('admin.updates.rollback') }}" class="inline" data-confirm="{{ __('admin.updates.rollback_confirm') }}">@csrf
                    <button class="btn btn-danger" type="submit">{{ __('admin.updates.rollback') }}</button>
                </form>
            </div>
        </section>
    @elseif ($status === 'done')
        <div class="alert alert-success">
            <strong>{{ __('admin.updates.done_title', ['from' => $info['installed'], 'version' => $info['version']]) }}</strong>
            {{ __('admin.updates.done_hint') }}
            @if (filled($state['migrate_output'] ?? null))
                <details><summary>{{ __('admin.updates.migrations') }}</summary><pre class="small">{{ $state['migrate_output'] }}</pre></details>
            @endif
            <form method="POST" action="{{ route('admin.updates.dismiss') }}">@csrf
                <button class="btn btn-secondary btn-sm" type="submit">{{ __('admin.updates.dismiss') }}</button>
            </form>
        </div>
    @elseif ($status === 'failed')
        <div class="alert alert-error">
            <strong>{{ __('admin.updates.failed_title', ['version' => $info['version']]) }}:</strong> {{ $state['error'] }}
            <ul class="plain-list">
                <li>{{ ($state['rolled_back'] ?? false) ? __('admin.updates.failed_rolled_back') : __('admin.updates.failed_untouched') }}</li>
                @if ($state['database_restored'] ?? false)<li>{{ __('admin.updates.failed_database') }}</li>@endif
                @isset($state['rollback_error'])
                    <li>{{ __('admin.updates.failed_rollback_error', ['error' => $state['rollback_error'], 'backup' => basename((string) ($state['backup'] ?? '–'))]) }}</li>
                @endisset
            </ul>
            <form method="POST" action="{{ route('admin.updates.dismiss') }}">@csrf
                <button class="btn btn-secondary btn-sm" type="submit">{{ __('admin.updates.dismiss') }}</button>
            </form>
        </div>
    @endif

    @unless (in_array($status, ['running', 'ready'], true))
        <section class="card">
            <h2>{{ __('admin.updates.github_title') }}</h2>
            <p class="small muted">{{ __('admin.updates.github_intro', ['repo' => $githubRepo]) }}</p>
            @if ($githubCheck && isset($githubCheck['version']))
                @if ($githubCheck['newer'])
                    <p><strong>{{ __('admin.updates.github_available', ['version' => $githubCheck['version']]) }}</strong></p>
                @else
                    <p>{{ __('admin.updates.github_up_to_date', ['version' => $version]) }} {{ __('admin.updates.github_newest', ['version' => $githubCheck['version']]) }}</p>
                @endif
            @endif
            <p class="small muted">
                {{ $githubCheck ? __('admin.updates.github_checked', ['date' => \App\Support\LocalTime::format(\Illuminate\Support\Carbon::parse($githubCheck['checked_at']))]) : __('admin.updates.github_never') }}
                @if (filled($githubCheck['url'] ?? null))
                    · <a href="{{ $githubCheck['url'] }}" target="_blank" rel="noopener noreferrer">{{ __('admin.updates.github_open') }}</a>
                @endif
            </p>
            @if (($githubCheck['newer'] ?? false) && filled($githubCheck['notes'] ?? null))
                <details>
                    <summary>{{ __('admin.updates.github_notes') }}</summary>
                    <pre class="small release-notes">{{ $githubCheck['notes'] }}</pre>
                </details>
            @endif
            @if ($gitCheckout)
                <p class="small">{{ __('admin.updates.github_git') }}</p>
            @endif
            <div class="actions">
                <form method="POST" action="{{ route('admin.updates.github.check') }}" class="inline">@csrf
                    <button class="btn btn-secondary" type="submit">{{ __('admin.updates.github_check') }}</button>
                </form>
                @if (($githubCheck['newer'] ?? false) && ! $gitCheckout)
                    <form method="POST" action="{{ route('admin.updates.github.download') }}" class="inline">@csrf
                        <button class="btn" type="submit">{{ __('admin.updates.github_download', ['version' => $githubCheck['version']]) }}</button>
                    </form>
                    <span class="small muted">{{ __('admin.updates.github_download_hint') }}</span>
                @endif
            </div>
        </section>
    @endunless

    <h2>{{ __('admin.updates.packages') }}</h2>
    @if ($packages)
        <div class="table-wrap">
            <table class="admin-table">
                <thead><tr>
                    <th>{{ __('admin.updates.name') }}</th><th>{{ __('admin.updates.version') }}</th><th>{{ __('admin.updates.kind') }}</th><th>{{ __('admin.updates.size') }}</th><th></th>
                </tr></thead>
                <tbody>
                    @foreach ($packages as $package)
                        <tr>
                            <td>{{ $package['name'] }}</td>
                            <td>{{ $package['version'] ?? '–' }}</td>
                            <td>{{ $package['version'] ? ($package['from'] ? __('admin.updates.delta', ['from' => $package['from']]) : __('admin.updates.full')) : '–' }}</td>
                            <td class="nowrap">{{ number_format($package['size'] / 1048576, 1) }} MB</td>
                            <td class="nowrap">
                                @unless ($status === 'running')
                                    <form method="POST" action="{{ route('admin.updates.check', $package['name']) }}" class="inline">@csrf
                                        <button class="btn btn-secondary btn-sm" type="submit">{{ __('admin.updates.check') }}</button>
                                    </form>
                                    <form method="POST" action="{{ route('admin.updates.destroy', $package['name']) }}" class="inline" data-confirm="{{ __('admin.updates.delete_confirm') }}">
                                        @csrf @method('DELETE')
                                        <button class="btn-link danger" type="submit">{{ __('admin.delete') }}</button>
                                    </form>
                                @endunless
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @else
        <p class="card muted">{{ __('admin.updates.no_packages') }}</p>
    @endif

    <div class="dash-grid">
        @unless ($status === 'running')
            <form method="POST" action="{{ route('admin.updates.upload') }}" enctype="multipart/form-data" class="card">
                @csrf
                <h2>{{ __('admin.updates.upload') }}</h2>
                <x-form.input name="package" type="file" :label="__('admin.updates.name')" accept=".zip,application/zip" required
                              :hint="__('admin.updates.upload_hint', ['mb' => $uploadLimit, 'dir' => $dir])" />
                <div class="actions"><button class="btn btn-secondary" type="submit">{{ __('admin.updates.upload_button') }}</button></div>
            </form>
        @endunless
        <section class="card">
            <h2>{{ __('admin.updates.how_title') }}</h2>
            <p class="small">{{ __('admin.updates.how', ['version' => $version]) }}</p>
        </section>
    </div>
@endsection
