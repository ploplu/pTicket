@extends('layouts.base')

@section('title', __('landing.confirm_title'))
@section('container-class', 'container-narrow')

@section('content')
    <section class="card">
        @if ($pending)
            <h1>{{ __('landing.confirm_title') }}</h1>
            <p>{{ __('landing.confirm_intro', ['email' => $pending->email]) }}</p>
            <dl class="facts">
                <dt>{{ __('landing.name') }}</dt><dd>{{ $pending->name }}</dd>
                <dt>{{ __('landing.subject') }}</dt><dd>{{ $pending->queue?->portalName() ?? $pending->subject }}</dd>
            </dl>
            <form method="POST" action="{{ route('request.confirm.store', $token) }}">
                @csrf
                <button class="btn" type="submit">{{ __('landing.confirm_button') }}</button>
            </form>
        @else
            <h1>{{ __('landing.link_invalid_title') }}</h1>
            <p>{{ __('landing.link_invalid', ['hours' => \App\Tickets\WebForm::CONFIRM_HOURS]) }}</p>
            <a class="btn btn-secondary" href="{{ route('home') }}">{{ __('landing.back') }}</a>
        @endif
    </section>
@endsection
