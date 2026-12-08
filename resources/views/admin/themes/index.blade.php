@extends('admin.layout')

@section('title', __('admin.nav.themes'))

@section('admin')
    <div class="page-head">
        <h1>{{ __('admin.nav.themes') }}</h1>
        <a class="btn" href="{{ route('admin.themes.create') }}">{{ __('admin.add') }}</a>
    </div>
    <p class="muted">{{ __('admin.themes.intro') }}</p>
    @error('theme')<div class="alert alert-error">{{ $message }}</div>@enderror

    <div class="theme-grid">
        @foreach ($themes as $theme)
            <article class="card theme-card">
                @include('admin.themes._preview', ['theme' => $theme])
                <div class="theme-card-body">
                    <strong>{{ $theme->name }}</strong>
                    <div class="muted small">
                        @if ($theme->is_default)<span class="badge badge-new">{{ __('admin.themes.default') }}</span>@endif
                        @if ($theme->is_system){{ __('admin.system') }} · @endif
                        {{ trans_choice('admin.themes.users', $theme->users_count, ['count' => $theme->users_count]) }}
                        @if ($theme->custom_css) · {{ __('admin.themes.has_css') }}@endif
                    </div>
                    @if ($problems = $theme->contrastProblems())
                        <div class="small danger">{{ trans_choice('admin.themes.contrast_count', count($problems), ['count' => count($problems)]) }}</div>
                    @endif
                </div>
                <div class="theme-card-actions">
                    @unless ($theme->is_default)
                        <form method="POST" action="{{ route('admin.themes.default', $theme) }}" class="inline">
                            @csrf
                            <button class="btn-link" type="submit">{{ __('admin.themes.make_default') }}</button>
                        </form>
                    @endunless
                    <a href="{{ route('admin.themes.create', ['from' => $theme->id]) }}">{{ __('admin.themes.copy') }}</a>
                    @unless ($theme->is_system)
                        <a href="{{ route('admin.themes.edit', $theme) }}">{{ __('admin.edit') }}</a>
                        @unless ($theme->is_default)
                            <form method="POST" action="{{ route('admin.themes.destroy', $theme) }}" class="inline" data-confirm="{{ __('admin.themes.confirm_delete') }}">
                                @csrf @method('DELETE')
                                <button class="btn-link danger" type="submit">{{ __('admin.delete') }}</button>
                            </form>
                        @endunless
                    @endunless
                </div>
            </article>
        @endforeach
    </div>
@endsection
