@extends('admin.layout')

@section('title', __('admin.nav.templates'))

@section('admin')
    <h1>{{ $template->exists ? $template->name : __('admin.templates.new') }}</h1>

    <form method="POST" class="card admin-form-narrow"
          action="{{ $template->exists ? route('admin.templates.update', $template) : route('admin.templates.store') }}">
        @csrf
        @if ($template->exists) @method('PUT') @endif

        <x-form.input name="name" :label="__('admin.name')" :value="$template->name" required maxlength="80" :hint="__('admin.templates.name_hint')" />
        <x-form.input name="subject" :label="__('tickets.subject')" :value="$template->subject" required maxlength="255" />
        <x-form.textarea name="body" :label="__('admin.templates.body')" :value="$template->body" rows="12" required :hint="__('admin.templates.body_hint')" />
        @include('admin._placeholders', ['insertTarget' => 'f-body f-subject', 'open' => true])

        @if ($rules->isNotEmpty() || $queues->isNotEmpty() || $autoReplyQueues->isNotEmpty() || $slots)
            <p class="muted small">
                @foreach ($slots as $slot){{ \Illuminate\Support\Str::ucfirst(__('admin.templates.slots.'.$slot)) }}<br>@endforeach
                @if ($rules->isNotEmpty()){{ __('admin.templates.used_by') }}: {{ $rules->pluck('name')->join(', ') }}<br>@endif
                @if ($queues->isNotEmpty()){{ __('admin.templates.alert_of') }}: {{ $queues->join(', ') }}<br>@endif
                @if ($autoReplyQueues->isNotEmpty()){{ __('admin.templates.auto_reply_of') }}: {{ $autoReplyQueues->join(', ') }}<br>@endif
                {{ __('admin.templates.changes_apply') }}
            </p>
        @endif

        <div class="actions">
            <a class="btn btn-secondary" href="{{ route('admin.templates.index') }}">{{ __('admin.cancel') }}</a>
            <button class="btn" type="submit">{{ __('admin.save') }}</button>
        </div>
    </form>

    @if ($preview)
        <section class="card admin-form-narrow">
            <h2>{{ __('admin.templates.preview') }}</h2>
            <p class="muted small">{{ $preview['ticket'] ? __('admin.templates.preview_hint', ['number' => $preview['ticket']->number]) : __('admin.templates.preview_webform') }}</p>
            <p class="template-preview-subject">{{ $preview['subject'] }}</p>
            <pre class="mail-text small template-preview">{{ $preview['body'] }}</pre>
        </section>
    @endif
@endsection
