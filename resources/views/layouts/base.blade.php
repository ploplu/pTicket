@inject('branding', 'App\Support\Branding')
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@hasSection('title')@yield('title') · @endif{{ $branding->name() }}</title>
    {{-- Tab icons made from the uploaded logo (Administration → Settings). --}}
    <link rel="icon" type="image/png" sizes="32x32" href="{{ $branding->faviconUrl(32) }}">
    <link rel="icon" type="image/png" sizes="192x192" href="{{ $branding->faviconUrl(192) }}">
    {{-- Installable web app (home screen on phones). --}}
    <link rel="manifest" href="{{ route('branding.manifest') }}">
    <meta name="theme-color" content="{{ $branding->themeColor(auth()->user()) }}">
    <link rel="apple-touch-icon" href="{{ $branding->iconUrl(180) }}">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="{{ $branding->name() }}">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ @filemtime(public_path('css/app.css')) }}">
    <link rel="stylesheet" href="{{ $branding->themeUrl(auth()->user()) }}">
    <script src="{{ asset('js/app.js') }}?v={{ @filemtime(public_path('js/app.js')) }}" defer></script>
    @stack('head')
</head>
@php($customSidebar = $__env->hasSection('sidebar'))
<body @class(['has-sidebar' => $sidebar || $customSidebar])>
    <header class="topbar">
        @if ($sidebar || $customSidebar)
            <button type="button" class="menu-toggle" data-drawer-toggle aria-controls="sidebar" aria-expanded="false">
                <span aria-hidden="true">☰</span><span class="sr-only">{{ __('tickets.menu') }}</span>
            </button>
        @endif
        <a class="brand" href="{{ url('/') }}">
            <img src="{{ $branding->logoUrl() }}" alt="">
            {{-- Signed in, phones need the room for the menu icons: logo only. --}}
            <span @class(['hide-sm' => auth()->check()])>{{ $branding->name() }}</span>
        </a>

        @if ($portalLinks['header']->isNotEmpty())
            <nav class="portal-links portal-links-header" aria-label="{{ __('portal.links') }}">
                @foreach ($portalLinks['header'] as $link)@include('partials.portal-link')@endforeach
            </nav>
        @endif

        @if (app(\App\Support\Installer::class)->isInstalled())
            @include('partials.lang-menu')
        @endif

        @auth
            <nav class="usermenu">
                @can('create', \App\Models\Ticket::class)
                    <a href="{{ route('tickets.create') }}" @class(['btn', 'btn-sm', 'new-ticket', 'active' => request()->routeIs('tickets.create')]) title="{{ __('tickets.new_ticket') }}">
                        <span aria-hidden="true">＋</span><span class="hide-sm">{{ __('tickets.new_ticket') }}</span>
                    </a>
                @endcan
                @can('faq:read')
                    <a href="{{ route('faq.index') }}" @class(['topnav-link', 'wide-only', 'active' => request()->routeIs('faq.*')]) title="{{ __('faq.title') }}">
                        <span aria-hidden="true">📚</span><span class="hide-sm">{{ __('faq.title') }}</span>
                    </a>
                @endcan
                @if (auth()->user()->isStaff())
                    <a href="{{ route('help.index') }}" @class(['topnav-link', 'wide-only', 'active' => request()->routeIs('help.*')]) title="{{ __('help.title') }}">
                        <span aria-hidden="true">❓</span><span class="hide-sm">{{ __('help.title') }}</span>
                    </a>
                @endif
                @if (auth()->user()->isStaff())
                    @php($unread = auth()->user()->unreadNotifications()->count())
                    <a href="{{ route('notifications.index') }}" @class(['topnav-link', 'bell', 'active' => request()->routeIs('notifications.*')])
                       title="{{ __('notifications.title') }}" aria-label="{{ trans_choice('notifications.bell', $unread, ['count' => $unread]) }}">
                        <span aria-hidden="true">🔔</span>@if ($unread)<span class="bell-count" aria-hidden="true">{{ $unread > 99 ? '99+' : $unread }}</span>@endif
                    </a>
                @endif
                @can('admin')
                    <a href="{{ route('admin.index') }}" @class(['topnav-link', 'wide-only', 'active' => request()->routeIs('admin.*')]) title="{{ __('admin.title') }}">
                        <span aria-hidden="true">⚙</span><span class="hide-sm">{{ __('admin.title') }}</span>
                    </a>
                @endcan
                <a href="{{ route('account.security') }}" class="usermenu-link" title="{{ __('account.security') }}">
                    <img class="avatar" src="{{ auth()->user()->avatarUrl(64) }}" alt="" width="32" height="32">
                    <span class="hide-sm">{{ auth()->user()->name }}</span>
                </a>
                <form method="POST" action="{{ route('logout') }}" class="wide-only">
                    @csrf
                    <button type="submit" class="btn btn-secondary btn-sm">{{ __('account.sign_out') }}</button>
                </form>

                {{-- Phones: the links above that don't fit go into this menu (works without JavaScript). --}}
                <details class="more-menu phone-only" data-dismissable>
                    <summary class="topnav-link" title="{{ __('account.more') }}">
                        <span aria-hidden="true">⋯</span><span class="sr-only">{{ __('account.more') }}</span>
                    </summary>
                    <div class="more-options card">
                        @can('faq:read')
                            <a href="{{ route('faq.index') }}" @class(['active' => request()->routeIs('faq.*')])><span aria-hidden="true">📚</span> {{ __('faq.title') }}</a>
                        @endcan
                        @if (auth()->user()->isStaff())
                            <a href="{{ route('help.index') }}" @class(['active' => request()->routeIs('help.*')])><span aria-hidden="true">❓</span> {{ __('help.title') }}</a>
                        @endif
                        @can('admin')
                            <a href="{{ route('admin.index') }}" @class(['active' => request()->routeIs('admin.*')])><span aria-hidden="true">⚙</span> {{ __('admin.title') }}</a>
                        @endcan
                        <a href="{{ route('account.security') }}" @class(['active' => request()->routeIs('account.*')])><span aria-hidden="true">👤</span> {{ auth()->user()->name }}</a>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit"><span aria-hidden="true">↪</span> {{ __('account.sign_out') }}</button>
                        </form>
                    </div>
                </details>
            </nav>
        @endauth
        @guest
            @if (Route::has('login') && ! request()->routeIs('login', 'mfa.*', 'password.*', 'install.*'))
                <nav class="usermenu">
                    <a class="btn btn-secondary btn-sm" href="{{ route('login') }}">{{ __('account.sign_in') }}</a>
                </nav>
            @endif
        @endguest
    </header>

    <div class="shell">
        @if ($customSidebar)
            <aside class="sidebar" id="sidebar">
                @yield('sidebar')
            </aside>
            <div class="drawer-backdrop" data-drawer-toggle></div>
        @elseif ($sidebar)
            <aside class="sidebar" id="sidebar">
                <nav aria-label="{{ __('tickets.filters') }}">
                    <a class="nav-item @if (request()->routeIs('home')) active @endif" href="{{ route('home') }}"><span class="nav-icon" aria-hidden="true">📊</span><span class="nav-label">{{ __('tickets.dashboard') }}</span></a>

                    <div class="nav-heading">{{ __('tickets.tickets') }}</div>
                    @php($currentFilter = request()->routeIs('tickets.index') ? request('filter', 'all') : null)
                    @foreach ($sidebar as $entry)
                        @if ($loop->index === 3)
                            <div class="nav-heading">{{ __('tickets.queues') }}</div>
                        @endif
                        <a href="{{ route('tickets.index', ['filter' => $entry['key']]) }}"
                           class="nav-item depth-{{ min($entry['depth'], 4) }} @if ($currentFilter === $entry['key']) active @endif">
                            <span class="nav-icon" aria-hidden="true">{{ $entry['icon'] }}</span>
                            <span class="nav-label">{{ $entry['label'] }}</span>
                            @if ($entry['count'])<span class="count">{{ $entry['count'] }}</span>@endif
                        </a>
                    @endforeach
                </nav>
            </aside>
            <div class="drawer-backdrop" data-drawer-toggle></div>
        @endif

        <main>
            <div class="container @yield('container-class')">
                @if (session('status'))
                    <div class="alert alert-success" role="status">{{ session('status') }}</div>
                @endif
                @if ($errors->has('bulk') || $errors->has('oauth'))
                    <div class="alert alert-error">{{ $errors->first('bulk') ?: $errors->first('oauth') }}</div>
                @endif

                @yield('content')
            </div>
            @if ($portalLinks['footer']->isNotEmpty() || $portalLinks['header']->isNotEmpty())
                <footer class="site-footer">
                    <nav class="portal-links" aria-label="{{ __('portal.links') }}">
                        @foreach ($portalLinks['footer'] as $link)@include('partials.portal-link')@endforeach
                        {{-- On phones the header has no room: its links come here instead. --}}
                        @foreach ($portalLinks['header'] as $link)<span class="portal-link-narrow">@include('partials.portal-link')</span>@endforeach
                    </nav>
                </footer>
            @endif
        </main>
    </div>

    @stack('scripts')
</body>
</html>
