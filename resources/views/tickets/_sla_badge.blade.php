{{-- One SLA clock (App\Tickets\SlaClock) as a coloured badge: met, missed, running, warning, overdue or paused. --}}
<span class="sla-badge sla-{{ $clock['state'] }}" title="{{ __('tickets.sla.metrics.'.$clock['metric']) }} · {{ __('tickets.sla.due_at', ['time' => \App\Support\LocalTime::format($clock['due'])]) }}">
    @switch($clock['state'])
        @case('met') ✓ {{ __('tickets.sla.met') }} @break
        @case('missed') ✗ {{ __('tickets.sla.missed', ['time' => \App\Tickets\SlaClock::duration($clock['minutes'])]) }} @break
        @case('overdue') ⚠ {{ __('tickets.sla.over', ['time' => \App\Tickets\SlaClock::duration($clock['minutes'])]) }} @break
        @case('paused') ⏸ {{ __('tickets.sla.left', ['time' => \App\Tickets\SlaClock::duration($clock['minutes'])]) }} @break
        @default ⏱ {{ __('tickets.sla.left', ['time' => \App\Tickets\SlaClock::duration($clock['minutes'])]) }}
    @endswitch
</span>
