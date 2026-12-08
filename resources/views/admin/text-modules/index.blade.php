@extends('admin.layout')

@section('title', __('admin.nav.text_modules'))

@section('admin')
    <div class="page-head">
        <h1>{{ __('admin.nav.text_modules') }}</h1>
        <a class="btn" href="{{ route('admin.text-modules.create') }}">{{ __('admin.add') }}</a>
    </div>
    <p class="muted">{{ __('admin.text_modules.intro') }}</p>

    @forelse ($modules as $module)
        <div @class(['card list-card', 'muted' => ! $module->active])>
            <div class="list-card-head">
                <strong>{{ $module->name }}</strong> <code>::{{ $module->keyword }}</code>
                @unless ($module->active)<span class="role-badge">{{ __('admin.inactive') }}</span>@endunless
                <span class="row-actions">
                    <a href="{{ route('admin.text-modules.edit', $module) }}">{{ __('admin.edit') }}</a>
                    <form method="POST" action="{{ route('admin.text-modules.destroy', $module) }}" class="inline" data-confirm="{{ __('admin.confirm_delete') }}">
                        @csrf @method('DELETE')
                        <button class="btn-link danger" type="submit">{{ __('admin.delete') }}</button>
                    </form>
                </span>
            </div>
            <pre class="mail-text small">{{ \Illuminate\Support\Str::limit($module->body, 300) }}</pre>
            <p class="muted small">{{ __('tickets.queue') }}: {{ $module->queue?->name ?? __('admin.text_modules.all_queues') }}</p>
        </div>
    @empty
        <p class="card muted">{{ __('admin.none_yet') }}</p>
    @endforelse
@endsection
