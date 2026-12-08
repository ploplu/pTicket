@extends('layouts.base')

@section('title', __('portal.my_tickets'))
@section('container-class', 'container-narrow')

@section('content')
    <h1>{{ $shared ? __('portal.org_tickets', ['name' => auth()->user()->organization->name]) : __('portal.my_tickets') }}</h1>

    @forelse ($tickets as $ticket)
        <a class="card portal-ticket" href="{{ route('portal.show', $ticket) }}">
            <span>
                <strong>{{ $ticket->subject }}</strong><br>
                <span class="muted small">{{ $ticket->number }} · {{ __('portal.last_update') }} {{ $ticket->last_activity_at?->diffForHumans() }}
                    @if ($shared && $ticket->customer_id !== auth()->id()) · {{ __('portal.opened_by', ['name' => $ticket->customer?->name]) }}@endif</span>
            </span>
            @include('tickets._badge', ['status' => $ticket->status])
        </a>
    @empty
        <div class="card muted">{{ __('portal.none') }}</div>
    @endforelse

    {{ $tickets->links() }}
@endsection
