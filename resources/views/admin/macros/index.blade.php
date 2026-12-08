@extends('admin.layout')

@section('title', __('admin.nav.macros'))

@section('admin')
    <div class="page-head">
        <h1>{{ __('admin.nav.macros') }}</h1>
        <a class="btn" href="{{ route('admin.macros.create') }}">{{ __('admin.add') }}</a>
    </div>
    <p class="muted">{{ __('admin.macros.intro') }}</p>

    @forelse ($macros as $macro)
        <div @class(['card list-card', 'muted' => ! $macro->active])>
            <div class="list-card-head">
                <strong>{{ $macro->label() }}</strong>
                @unless ($macro->active)<span class="role-badge">{{ __('admin.inactive') }}</span>@endunless
                <span class="row-actions">
                    <a href="{{ route('admin.macros.edit', $macro) }}">{{ __('admin.edit') }}</a>
                    <form method="POST" action="{{ route('admin.macros.destroy', $macro) }}" class="inline" data-confirm="{{ __('admin.confirm_delete') }}">
                        @csrf @method('DELETE')
                        <button class="btn-link danger" type="submit">{{ __('admin.delete') }}</button>
                    </form>
                </span>
            </div>
            <p class="small muted">{{ collect(array_keys((array) $macro->changes))->map(fn ($k) => __('admin.macros.fields.'.$k))->join(' · ') }}</p>
        </div>
    @empty
        <p class="card muted">{{ __('admin.none_yet') }}</p>
    @endforelse
@endsection
