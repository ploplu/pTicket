@extends('layouts.base')

@inject('branding', 'App\Support\Branding')

@section('title', __('landing.title'))
@section('container-class', 'container-landing')

@section('content')
    <section class="landing-hero">
        <h1>{{ __('landing.heading', ['name' => $branding->name()]) }}</h1>
        <p class="muted">{{ $formEnabled ? __('landing.lead') : __('landing.lead_no_form') }}</p>
    </section>

    @if (session('request_status'))
        <div class="alert alert-success" role="status">{{ session('request_status') }}</div>
    @endif

    <div @class(['landing-grid', 'landing-grid-single' => ! $formEnabled])>
        @if ($formEnabled)
            <form class="card landing-form" method="POST" action="{{ route('request.store') }}" aria-labelledby="request-title">
                @csrf
                <h2 id="request-title">{{ __('landing.form_title') }}</h2>
                <p class="muted small">{{ $confirm ? __('landing.form_hint_confirm') : __('landing.form_hint') }}</p>

                @error('form')<div class="alert alert-error" role="alert">{{ $message }}</div>@enderror

                <div class="grid-2">
                    <x-form.input name="name" :label="__('landing.name')" required maxlength="100" autocomplete="name" />
                    <x-form.input name="email" type="email" :label="__('landing.email')" required maxlength="255" autocomplete="email" />
                </div>
                @php($chosen = (int) old('queue_id', $topics->count() === 1 ? $topics->first()->id : 0))
                <div class="field topic-field">
                    <label for="queue_id">{{ __('landing.subject') }}</label>
                    <select id="queue_id" name="queue_id" required @error('queue_id') aria-invalid="true" aria-describedby="queue_id-error" @enderror>
                        @if ($topics->count() > 1)
                            <option value="" disabled @selected(! $chosen)>{{ __('landing.choose_topic') }}</option>
                        @endif
                        @foreach ($topics as $topic)
                            <option value="{{ $topic->id }}" @selected($chosen === $topic->id)>{{ trim($topic->icon.' '.$topic->portalName()) }}</option>
                        @endforeach
                    </select>
                    {{-- The description of the chosen topic (switched by data-show-when). --}}
                    @foreach ($topics as $topic)
                        @if ($topic->portalDescription())
                            <p class="topic-description" data-show-when="queue_id={{ $topic->id }}" @if ($chosen !== $topic->id) hidden @endif>{{ $topic->portalDescription() }}</p>
                        @endif
                    @endforeach
                    @error('queue_id')<div class="error" id="queue_id-error">{{ __('landing.pick_topic') }}</div>@enderror
                </div>
                <x-form.textarea name="body" :label="__('landing.message')" rows="7" required maxlength="20000" />

                {{-- For bots only: hidden from people and screen readers, never filled in by hand. --}}
                <div class="hp-field" aria-hidden="true">
                    <label for="website">Website</label>
                    <input type="text" id="website" name="website" tabindex="-1" autocomplete="off">
                </div>
                <input type="hidden" name="started" value="{{ $started }}">
                @include('partials.captcha', ['captchaForm' => 'request'])

                <div class="actions"><button class="btn" type="submit">{{ __('landing.send') }}</button></div>
            </form>
        @endif

        <aside class="landing-side">
            <section class="card">
                <h2>{{ __('landing.signin_title') }}</h2>
                <p class="muted small">{{ __('landing.signin_hint') }}</p>
                <a class="btn" href="{{ route('login') }}">{{ __('account.sign_in') }}</a>
            </section>
            <section class="card">
                <h2>{{ __('landing.existing_title') }}</h2>
                <p class="muted small">{{ __('landing.existing_hint') }}</p>
            </section>
        </aside>
    </div>
@endsection
