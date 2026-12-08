@extends('layouts.base')

@section('title', __('dashboard.title'))
@section('container-class', 'container-wide')

@php
    $stateName = fn (string $state) => $byStatus->first(fn ($row) => $row['status']->state->value === $state)['status']->name ?? __('tickets.states.'.$state);
    $stateLink = fn (string $state) => route('tickets.index', ['filter' => 'all', 'state' => in_array($state, ['open', 'paused'], true) ? 'active' : $state]);
@endphp

@section('content')
    <h1>{{ __('dashboard.title') }}</h1>

    <section class="kpis">
        <a class="kpi" href="{{ route('tickets.index', ['filter' => 'mine']) }}">
            <span class="kpi-value">{{ $myActiveCount }}</span>
            <span class="kpi-label">{{ __('dashboard.my_active') }}</span>
        </a>
        <a class="kpi" href="{{ route('tickets.index', ['filter' => 'unassigned']) }}">
            <span class="kpi-value">{{ $unassigned }}</span>
            <span class="kpi-label">{{ __('dashboard.unassigned') }}</span>
        </a>
        <div class="kpi">
            <span class="kpi-value">{{ $newToday }}</span>
            <span class="kpi-label">{{ __('dashboard.new_today') }}</span>
        </div>
        <div class="kpi">
            <span class="kpi-value">{{ $newThisWeek }}</span>
            <span class="kpi-label">{{ __('dashboard.new_week') }}</span>
        </div>
        <div class="kpi">
            <span class="kpi-value">{{ \App\Tickets\DashboardStats::duration($firstResponse['seconds']) }}</span>
            <span class="kpi-label">{{ __('dashboard.first_response') }}</span>
            <span class="kpi-hint">{{ __('dashboard.first_response_hint', ['count' => $firstResponse['count'], 'days' => \App\Tickets\DashboardStats::RESPONSE_DAYS]) }}</span>
        </div>
    </section>

    <div class="dash-grid">
        {{-- Week/month switch without JavaScript: the checked radio shows its panel (see .mail-tabs in app.css). --}}
        <section class="card dash-wide mail-card">
            <div class="mail-head">
                <h2>{{ __('dashboard.mail_title') }}</h2>
                <div class="mail-tabs" role="radiogroup" aria-label="{{ __('dashboard.period') }}">
                    <input type="radio" name="mail-period" id="mail-week" checked>
                    <label for="mail-week">{{ __('dashboard.this_week') }}</label>
                    <input type="radio" name="mail-period" id="mail-month">
                    <label for="mail-month">{{ __('dashboard.this_month', ['month' => $mail['month']['start']->isoFormat('MMMM')]) }}</label>
                </div>
            </div>
            @include('dashboard._mail-chart', ['data' => $mail['week'], 'period' => 'week'])
            @include('dashboard._mail-chart', ['data' => $mail['month'], 'period' => 'month'])
        </section>

        <section class="card">
            <h2>{{ __('dashboard.mine_list') }}</h2>
            @forelse ($myActive as $ticket)
                <a class="dash-ticket prio-{{ $ticket->priority }}" href="{{ route('tickets.show', $ticket) }}">
                    <span class="dash-ticket-subject">{{ $ticket->subject ?: __('tickets.no_subject') }}</span>
                    <span class="muted small">{{ $ticket->number }} · {{ $ticket->queue?->name }} · {{ $ticket->customer?->name }}</span>
                    @include('tickets._badge', ['status' => $ticket->status])
                </a>
            @empty
                <p class="muted">{{ __('dashboard.mine_none') }}</p>
            @endforelse
            @if ($myActiveCount > $myActive->count())
                <p class="small"><a href="{{ route('tickets.index', ['filter' => 'mine']) }}">{{ __('dashboard.show_all') }} ({{ $myActiveCount }})</a></p>
            @endif
        </section>

        <section class="card">
            <h2>{{ __('dashboard.per_queue') }}</h2>
            @php($queueMax = max(1, $perQueue->max('total') ?? 0))
            @forelse ($perQueue as $row)
                <a class="queue-row depth-{{ min($row['queue']->depth, 4) }}" href="{{ route('tickets.index', ['filter' => 'queue-'.$row['queue']->id]) }}">
                    <span class="queue-name">{{ $row['queue']->name }}</span>
                    <svg class="stack" viewBox="0 0 100 10" preserveAspectRatio="none" aria-hidden="true">
                        @php($x = 0)
                        @foreach (['new', 'open', 'paused'] as $state)
                            @if ($row[$state])
                                @php($w = round($row[$state] / $queueMax * 100, 2))
                                <rect class="seg-{{ $state }}" x="{{ $x }}" y="0" width="{{ $w }}" height="10"></rect>
                                @php($x += $w)
                            @endif
                        @endforeach
                    </svg>
                    <span class="queue-count" title="{{ $stateName('new') }} {{ $row['new'] }} · {{ $stateName('open') }} {{ $row['open'] }} · {{ $stateName('paused') }} {{ $row['paused'] }}">{{ $row['total'] }}</span>
                </a>
            @empty
                <p class="muted">{{ __('dashboard.no_queues') }}</p>
            @endforelse
            @if ($perQueue->isNotEmpty())
                <p class="legend small muted">
                    <span class="dot seg-new"></span> {{ $stateName('new') }}
                    <span class="dot seg-open"></span> {{ $stateName('open') }}
                    <span class="dot seg-paused"></span> {{ $stateName('paused') }}
                </p>
            @endif
        </section>

        <section class="card">
            <h2>{{ __('dashboard.by_status') }}</h2>
            <ul class="status-totals">
                @foreach ($byStatus as $row)
                    <li>
                        <a href="{{ $stateLink($row['status']->state->value) }}">@include('tickets._badge', ['status' => $row['status']])</a>
                        <span class="status-count">{{ $row['count'] }}</span>
                    </li>
                @endforeach
                <li class="status-sum"><span>{{ __('dashboard.total') }}</span><span class="status-count">{{ $byStatus->sum('count') }}</span></li>
            </ul>
        </section>

        <section class="card">
            <h2>{{ __('dashboard.daily', ['days' => count($daily)]) }}</h2>
            @php($bar = 20)
            <svg class="chart" viewBox="0 0 {{ count($daily) * $bar }} 118" role="img" aria-labelledby="chart-desc">
                <desc id="chart-desc">{{ __('dashboard.created') }} / {{ __('dashboard.closed') }}</desc>
                <line class="chart-axis" x1="0" y1="100.5" x2="{{ count($daily) * $bar }}" y2="100.5"></line>
                @foreach ($daily as $i => $day)
                    @php($hc = round($day['created'] / $dailyMax * 96, 2))
                    @php($hx = round($day['closed'] / $dailyMax * 96, 2))
                    <g>
                        <title>{{ $day['date']->isoFormat('ddd D MMM') }}: {{ __('dashboard.created') }} {{ $day['created'] }}, {{ __('dashboard.closed') }} {{ $day['closed'] }}</title>
                        <rect class="bar-created" x="{{ $i * $bar + 3 }}" y="{{ 100 - $hc }}" width="7" height="{{ $hc }}"></rect>
                        <rect class="bar-closed" x="{{ $i * $bar + 10 }}" y="{{ 100 - $hx }}" width="7" height="{{ $hx }}"></rect>
                        @if ($i % 2 === (count($daily) - 1) % 2)
                            <text class="chart-label" x="{{ $i * $bar + 10 }}" y="114" text-anchor="middle">{{ $day['date']->format('j') }}</text>
                        @endif
                    </g>
                @endforeach
            </svg>
            <p class="legend small muted">
                <span class="dot bar-created"></span> {{ __('dashboard.created') }}
                <span class="dot bar-closed"></span> {{ __('dashboard.closed') }}
            </p>
            <table class="sr-only">
                <thead><tr><th>{{ __('dashboard.day') }}</th><th>{{ __('dashboard.created') }}</th><th>{{ __('dashboard.closed') }}</th></tr></thead>
                <tbody>
                    @foreach ($daily as $day)
                        <tr><td>{{ $day['date']->toDateString() }}</td><td>{{ $day['created'] }}</td><td>{{ $day['closed'] }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </section>
    </div>
@endsection
