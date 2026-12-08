@extends('admin.layout')

@section('title', __('admin.prefilter.test'))

@section('admin')
    <h1>{{ __('admin.prefilter.test') }}</h1>
    <p class="muted">{{ __('admin.prefilter.test_intro') }}</p>

    @if ($result)
        @if (isset($result['error']))
            <div class="alert alert-error">{{ __('admin.prefilter.parse_error', ['error' => $result['error']]) }}</div>
        @else
            @php($d = $result['decision'])
            <section class="card">
                <h2>{{ __('admin.prefilter.result') }}</h2>
                <dl class="article-meta result-list">
                    <dt>{{ __('admin.prefilter.from') }}</dt><dd>{{ $result['from'] }} @if ($result['known_sender'])<span class="muted small">({{ __('admin.prefilter.known_sender') }})</span>@endif</dd>
                    <dt>{{ __('admin.prefilter.recipients') }}</dt><dd>{{ implode(', ', $result['recipients']) ?: '–' }}</dd>
                    <dt>{{ __('tickets.subject') }}</dt><dd>{{ $result['subject'] ?: '–' }}</dd>
                    <dt>{{ __('admin.prefilter.destination') }}</dt>
                    <dd><strong>{{ $d->trash ? __('admin.prefilter.actions.trash') : ($result['queue'] ?? '–') }}</strong> <span class="muted small">({{ __('admin.prefilter.reasons.'.$d->reason) }})</span></dd>
                    <dt>{{ __('admin.customers.classification') }}</dt><dd>{{ __('admin.classifications.'.$d->classification->value) }}</dd>
                    <dt>{{ __('admin.prefilter.matched') }}</dt><dd>{{ implode(', ', $d->matchedRules) ?: __('admin.prefilter.no_match') }}</dd>
                    <dt>{{ __('tickets.tags') }}</dt>
                    <dd>@forelse ($d->tags as $name)<span class="tag">{{ $name }}</span> @empty – @endforelse</dd>
                </dl>
            </section>
        @endif
    @endif

    <form method="POST" action="{{ route('admin.prefilter.test.run') }}" class="card">
        @csrf
        <x-form.select name="mail_account_id" :label="__('admin.prefilter.received_by')" :options="$accounts->all()" required />
        <x-form.textarea name="raw" :label="__('admin.prefilter.raw')" rows="14" required class="mono"
                         :placeholder="implode(PHP_EOL, ['From: Someone <someone@example.com>', 'To: support@example.com', 'Subject: Hello', '', 'Body'])" />
        @if ($accounts->isEmpty())
            <p class="muted">{{ __('admin.prefilter.needs_account') }}</p>
        @endif
        <div class="actions"><button class="btn" type="submit" @disabled($accounts->isEmpty())>{{ __('admin.prefilter.run') }}</button></div>
    </form>
@endsection
