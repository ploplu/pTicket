@extends('admin.layout')

@section('title', __('admin.nav.templates'))

@section('admin')
    <div class="page-head">
        <h1>{{ __('admin.nav.templates') }}</h1>
        <a class="btn" href="{{ route('admin.templates.create') }}">{{ __('admin.add') }}</a>
    </div>
    <p class="muted">{{ __('admin.templates.intro') }}</p>
    @error('template')<div class="alert alert-error">{{ $message }}</div>@enderror

    @forelse ($templates as $template)
        <div class="card list-card">
            <div class="list-card-head">
                <strong>{{ $template->name }}</strong>
                <span class="row-actions">
                    <a href="{{ route('admin.templates.edit', $template) }}">{{ __('admin.edit') }}</a>
                    <form method="POST" action="{{ route('admin.templates.destroy', $template) }}" class="inline" data-confirm="{{ __('admin.confirm_delete') }}">
                        @csrf @method('DELETE')
                        <button class="btn-link danger" type="submit">{{ __('admin.delete') }}</button>
                    </form>
                </span>
            </div>
            <p class="small"><span class="muted">{{ __('tickets.subject') }}:</span> {{ $template->subject }}</p>
            <pre class="mail-text small">{{ \Illuminate\Support\Str::limit($template->body, 400) }}</pre>
            <p class="muted small">
                {{ __('admin.templates.used_by') }}: {{ $usage->get($template->id)?->pluck('name')->join(', ') ?: __('admin.templates.unused') }}
                @if ($queueUsage['alert']->has($template->id))<br>{{ __('admin.templates.alert_of') }}: {{ $queueUsage['alert']->get($template->id)->join(', ') }}@endif
                @foreach (array_keys($slotIds, $template->id, true) as $slot)<br>{{ \Illuminate\Support\Str::ucfirst(__('admin.templates.slots.'.$slot)) }}@endforeach
                @if ($queueUsage['auto_reply']->has($template->id))<br>{{ __('admin.templates.auto_reply_of') }}: {{ $queueUsage['auto_reply']->get($template->id)->join(', ') }}@endif
            </p>
        </div>
    @empty
        <p class="card muted">{{ __('admin.none_yet') }}</p>
    @endforelse
@endsection
