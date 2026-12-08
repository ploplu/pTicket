@extends('admin.layout')

@section('title', __('admin.nav.job_log'))

@section('admin')
    <h1>{{ \App\Support\AdminMenu::icon('job_log') }} {{ __('admin.nav.job_log') }}</h1>
    <p class="muted">{{ __('admin.job_log.intro', ['days' => (int) config('logging.channels.jobs.days', 30)]) }}</p>

    @if ($failed->isNotEmpty())
        <section class="card failed-jobs">
            <div class="section-head">
                <h2>{{ __('admin.job_log.failed_title') }} ({{ $failed->count() }})</h2>
                <form method="POST" action="{{ route('admin.job-log.failed.flush') }}" data-confirm="{{ __('admin.job_log.failed_confirm_all') }}">
                    @csrf @method('DELETE')
                    <button class="btn btn-secondary btn-sm" type="submit">{{ __('admin.job_log.failed_remove_all') }}</button>
                </form>
            </div>
            <p class="small muted">{{ __('admin.job_log.failed_intro') }}</p>
            <div class="table-wrap">
                <table class="admin-table job-log-table">
                    <thead><tr>
                        <th>{{ __('admin.job_log.when') }}</th><th>{{ __('admin.job_log.failed_job') }}</th><th>{{ __('admin.job_log.details') }}</th><th>{{ __('admin.job_log.failed_error') }}</th><th></th>
                    </tr></thead>
                    <tbody>
                        @foreach ($failed as $job)
                            <tr>
                                <td class="nowrap small">{{ $job['failed_at'] ? \App\Support\LocalTime::format($job['failed_at'], 'Y-m-d H:i:s') : '–' }}</td>
                                <td>{{ $job['job'] }}</td>
                                <td class="small job-log-context">
                                    @if ($job['ticket'])
                                        <span class="log-kv"><span class="muted">ticket</span> <a href="{{ route('tickets.show', $job['ticket']) }}">{{ $job['ticket']->number }}</a></span>
                                    @endif
                                    @foreach ($job['details'] as $key => $value)
                                        <span class="log-kv"><span class="muted">{{ $key }}</span> {{ $value }}</span>
                                    @endforeach
                                </td>
                                <td class="small job-log-context">{{ $job['error'] }}</td>
                                <td>
                                    <form method="POST" action="{{ route('admin.job-log.failed.forget', $job['id']) }}" data-confirm="{{ __('admin.job_log.failed_confirm') }}">
                                        @csrf @method('DELETE')
                                        <button class="btn-link danger" type="submit">{{ __('admin.job_log.failed_remove') }}</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif

    @if (! $files)
        <div class="card muted">{{ __('admin.job_log.none') }}</div>
    @else
        <form class="toolbar" method="GET" action="{{ route('admin.job-log.index') }}">
            <label class="sr-only" for="log-day">{{ __('admin.job_log.day') }}</label>
            <select id="log-day" name="day" data-autosubmit>
                @foreach ($files as $date => $file)
                    <option value="{{ $date }}" @selected($date === $day)>{{ $date }} ({{ number_format($file['size'] / 1024, 0) }} KB)</option>
                @endforeach
            </select>
            <label class="sr-only" for="log-level">{{ __('admin.job_log.level') }}</label>
            <select id="log-level" name="level" data-autosubmit>
                @foreach (['all', 'warning', 'error'] as $level)
                    <option value="{{ $level }}" @selected($filters['level'] === $level)>{{ __('admin.job_log.levels.'.$level) }}</option>
                @endforeach
            </select>
            <label class="sr-only" for="log-q">{{ __('admin.job_log.search') }}</label>
            <input type="search" id="log-q" name="q" value="{{ $filters['q'] }}" placeholder="{{ __('admin.job_log.search') }}" class="toolbar-search">
            <button class="btn btn-secondary" type="submit">{{ __('tickets.apply') }}</button>
            <a class="btn btn-secondary" href="{{ route('admin.job-log.download', $day) }}">⬇ {{ __('admin.job_log.download') }}</a>
        </form>

        @if ($truncated)
            <div class="alert alert-warning">{{ __('admin.job_log.truncated', ['size' => '5 MB']) }}</div>
        @endif

        @if ($entries->isEmpty())
            <div class="card muted">{{ __('admin.job_log.no_match') }}</div>
        @else
            <div class="table-wrap">
                <table class="admin-table job-log-table">
                    <thead><tr>
                        <th>{{ __('admin.job_log.when') }}</th><th>{{ __('admin.job_log.level') }}</th><th>{{ __('admin.job_log.message') }}</th><th>{{ __('admin.job_log.details') }}</th>
                    </tr></thead>
                    <tbody>
                        @foreach ($entries as $entry)
                            <tr @class(['job-log-error' => in_array($entry['level'], \App\Support\JobLogReader::ERROR_LEVELS, true)])>
                                <td class="nowrap small">{{ $entry['time'] ? \App\Support\LocalTime::format($entry['time'], 'Y-m-d H:i:s') : '–' }}</td>
                                <td><span class="badge log-level log-level-{{ strtolower($entry['level']) }}">{{ strtolower($entry['level']) }}</span></td>
                                <td>{{ $entry['message'] }}</td>
                                <td class="small job-log-context">
                                    @foreach ($entry['context'] as $key => $value)
                                        <span class="log-kv"><span class="muted">{{ $key }}</span> {{ \App\Support\JobLogReader::display($value) }}</span>
                                    @endforeach
                                    @if ($entry['more'] !== '')
                                        <details><summary class="muted">…</summary><pre>{{ $entry['more'] }}</pre></details>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            {{ $entries->links() }}
        @endif

        <p class="small muted">{{ __('admin.job_log.routine_hint') }}</p>
    @endif
@endsection
