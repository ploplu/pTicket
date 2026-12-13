@extends('layouts.base')

@section('container-class', 'container-wide')

{{-- On admin pages the left sidebar holds the admin menu instead of the ticket filters. --}}
@section('sidebar')
    <nav aria-label="{{ __('admin.title') }}">
        <a class="nav-item" href="{{ route('home') }}"><span class="nav-icon" aria-hidden="true">←</span><span class="nav-label">{{ __('admin.menu.back') }}</span></a>
        <a @class(['nav-item', 'active' => request()->routeIs('admin.index')]) href="{{ route('admin.index') }}">
            <span class="nav-icon" aria-hidden="true">{{ \App\Support\AdminMenu::icon('overview') }}</span>
            <span class="nav-label">{{ __('admin.menu.overview') }}</span>
        </a>

        @foreach (\App\Support\AdminMenu::groupsFor(auth()->user()) as $group => $sections)
            <div class="nav-heading">{{ __('admin.menu.groups.'.$group) }}</div>
            @foreach ($sections as $key => $route)
                <a @class(['nav-item', 'active' => \App\Support\AdminMenu::isActive($route, $key)]) href="{{ route($route) }}">
                    <span class="nav-icon" aria-hidden="true">{{ \App\Support\AdminMenu::icon($key) }}</span>
                    <span class="nav-label">{{ __('admin.nav.'.$key) }}</span>
                </a>
            @endforeach
        @endforeach
    </nav>
@endsection

@section('content')
    @unless (request()->routeIs('admin.index'))
        <nav class="breadcrumb" aria-label="{{ __('admin.menu.breadcrumb') }}">
            <a href="{{ route('admin.index') }}">{{ __('admin.title') }}</a>
        </nav>
    @endunless

    @yield('admin')
@endsection
