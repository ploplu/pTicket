@extends('layouts.base')

@section('title', __('install.title'))
@section('container-class', 'container-narrow')

@section('content')
    <h1>{{ __('install.title') }}</h1>
    @include('install._steps', ['current' => 'requirements'])

    <div class="card">
        <p class="muted">{{ __('install.requirements_intro') }}</p>

        <ul class="checklist">
            @foreach ($requirements as $check)
                <li>
                    @if ($check['ok'])
                        <span class="ok" aria-label="ok">✔</span>
                    @elseif ($check['required'])
                        <span class="fail" aria-label="failed">✘</span>
                    @else
                        <span class="warn" aria-label="warning">!</span>
                    @endif
                    <span>{{ $check['label'] }} @unless ($check['required'])<span class="muted small">({{ __('install.optional') }})</span>@endunless</span>
                </li>
            @endforeach
        </ul>

        @unless ($ready)
            <div class="alert alert-error">{{ __('install.requirements_failed') }}</div>
        @endunless

        <div class="actions">
            <a class="btn btn-secondary" href="{{ route('install.welcome') }}">{{ __('install.recheck') }}</a>
            @if ($ready)
                <a class="btn" href="{{ route('install.database') }}">{{ __('install.continue') }}</a>
            @endif
        </div>
    </div>
@endsection
