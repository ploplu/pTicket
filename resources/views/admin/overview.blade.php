@extends('admin.layout')

@section('title', __('admin.title'))

@section('admin')
    <h1>{{ __('admin.title') }}</h1>

    @if ($warnings)
        <div class="alert alert-error">
            <strong>{{ __('admin.overview.attention') }}</strong>
            <ul class="plain-list">
                @foreach ($warnings as $warning)
                    <li>{{ $warning }}</li>
                @endforeach
            </ul>
        </div>
    @else
        <div class="alert alert-success">{{ __('admin.overview.all_good') }}</div>
    @endif

    @foreach (\App\Support\AdminMenu::groupsFor(auth()->user()) as $group => $sections)
        <section class="admin-group">
            <h2>{{ __('admin.menu.groups.'.$group) }}</h2>
            <div class="admin-cards">
                @foreach ($sections as $key => $route)
                    <a class="admin-card" href="{{ route($route) }}">
                        <span class="admin-card-title">
                            <span aria-hidden="true">{{ \App\Support\AdminMenu::icon($key) }}</span>
                            <span class="admin-card-label">{{ __('admin.nav.'.$key) }}</span>
                            @isset($counts[$key])<span class="count">{{ $counts[$key] }}</span>@endisset
                        </span>
                        <span class="admin-card-text">{{ __('admin.menu.describe.'.$key) }}</span>
                    </a>
                @endforeach
            </div>
        </section>
    @endforeach

    <p class="small muted">{{ __('admin.overview.version', ['version' => $version]) }}</p>
@endsection
