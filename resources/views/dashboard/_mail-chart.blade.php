{{-- Received mails per day, stacked by queue, plus received/sent per queue. Expects $data (DashboardStats::mail) and $period. --}}
@php
    $bar = $period === 'week' ? 40 : 20;
    $width = count($data['days']) * $bar;
    $gap = $period === 'week' ? 8 : 3;
@endphp
<div class="mail-panel mail-panel-{{ $period }}">
    <p class="small muted">
        {{ __('dashboard.mail_summary', ['received' => $data['received'], 'sent' => $data['sent']]) }}
    </p>

    <svg class="chart" viewBox="0 0 {{ $width }} 118" role="img" aria-labelledby="mail-{{ $period }}-desc">
        <desc id="mail-{{ $period }}-desc">{{ __('dashboard.mail_chart_desc') }}</desc>
        <line class="chart-axis" x1="0" y1="100.5" x2="{{ $width }}" y2="100.5"></line>
        @foreach ($data['days'] as $i => $day)
            <g @class(['chart-future' => $day['future']])>
                @php
                    $tip = $day['date']->isoFormat('ddd D MMM').': '.trans_choice('dashboard.mails', $day['total']);
                    foreach ($data['queues'] as $queue) {
                        if ($day['queues'][$queue['color']] ?? 0) {
                            $tip .= "\n".$queue['name'].': '.$day['queues'][$queue['color']];
                        }
                    }
                @endphp
                <title>{{ $tip }}</title>
                {{-- Transparent hit area so the tooltip also works on empty days. --}}
                <rect class="chart-hit" x="{{ $i * $bar }}" y="0" width="{{ $bar }}" height="100"></rect>
                @php($y = 100)
                @foreach ($day['queues'] as $slot => $count)
                    @php($h = round($count / $data['max'] * 96, 2))
                    @php($y -= $h)
                    <rect class="mq-{{ $slot }}" x="{{ $i * $bar + $gap }}" y="{{ $y }}" width="{{ $bar - 2 * $gap }}" height="{{ $h }}"></rect>
                @endforeach
                @if ($period === 'week' || $i === 0 || ($i + 1) % 5 === 0)
                    <text class="chart-label" x="{{ $i * $bar + $bar / 2 }}" y="114" text-anchor="middle">{{ $period === 'week' ? $day['date']->isoFormat('dd') : $day['date']->format('j') }}</text>
                @endif
            </g>
        @endforeach
    </svg>

    @if ($data['queues'])
        <table class="mail-table">
            <thead>
                <tr><th>{{ __('dashboard.queue') }}</th><th class="num">{{ __('dashboard.received') }}</th><th class="num">{{ __('dashboard.sent') }}</th></tr>
            </thead>
            <tbody>
                @foreach ($data['queues'] as $queue)
                    <tr>
                        <td>
                            <span class="dot mq-{{ $queue['color'] }}"></span>
                            @if ($queue['id'])
                                <a href="{{ route('tickets.index', ['filter' => 'queue-'.$queue['id']]) }}">{{ $queue['name'] }}</a>
                            @else
                                {{ $queue['name'] }}
                            @endif
                        </td>
                        <td class="num">{{ $queue['received'] }}</td>
                        <td class="num">{{ $queue['sent'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @else
        <p class="muted">{{ __('dashboard.mail_none') }}</p>
    @endif
</div>
