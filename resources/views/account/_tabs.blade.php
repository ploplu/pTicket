<nav class="admin-nav" aria-label="{{ __('account.account') }}">
    @if (auth()->user()->isStaff())
        <a href="{{ route('account.profile') }}" @class(['active' => request()->routeIs('account.profile*')])><span aria-hidden="true">👤</span> {{ __('account.profile') }}</a>
    @endif
    @if (auth()->user()->isStaff())
        <a href="{{ route('account.notifications') }}" @class(['active' => request()->routeIs('account.notifications*')])><span aria-hidden="true">🔔</span> {{ __('notifications.settings') }}</a>
    @endif
    <a href="{{ route('account.security') }}" @class(['active' => request()->routeIs('account.security*')])><span aria-hidden="true">🔒</span> {{ __('account.security') }}</a>
    <a href="{{ route('account.appearance') }}" @class(['active' => request()->routeIs('account.appearance*')])><span aria-hidden="true">🎨</span> {{ __('account.appearance') }}</a>
</nav>
