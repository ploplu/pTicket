{{-- Heading and tabs shared by the sign-in pages: password, Microsoft 365, directory. --}}
<h1>{{ __('admin.nav.sign_in') }}</h1>

<nav class="admin-nav" aria-label="{{ __('admin.nav.sign_in') }}">
    @foreach (['password' => 'admin.sign-in.edit', 'microsoft' => 'admin.microsoft.edit', 'directory' => 'admin.directory.edit'] as $tab => $route)
        @if (request()->routeIs($route))
            <a href="{{ route($route) }}" class="active" aria-current="page">{{ __('admin.sign_in.tabs.'.$tab) }}</a>
        @else
            <a href="{{ route($route) }}">{{ __('admin.sign_in.tabs.'.$tab) }}</a>
        @endif
    @endforeach
</nav>
