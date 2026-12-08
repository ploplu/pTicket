@extends('admin.layout')

@section('title', __('admin.nav.staff'))

@section('admin')
    <div class="page-head">
        <h1>{{ __('admin.nav.staff') }}</h1>
        <a class="btn" href="{{ route('admin.staff.create', ['role' => $role->value]) }}">{{ __('admin.staff.add.'.$role->value) }}</a>
    </div>
    @error('staff')<div class="alert alert-error">{{ $message }}</div>@enderror

    <nav class="admin-nav" aria-label="{{ __('admin.staff.role') }}">
        @foreach ([\App\Enums\UserType::Admin, \App\Enums\UserType::Operator] as $tab)
            <a href="{{ route('admin.staff.index', ['role' => $tab->value]) }}" @class(['active' => $role === $tab])
               @if ($role === $tab) aria-current="page" @endif>
                {{ __('admin.staff.tabs.'.$tab->value) }} <span class="muted">({{ $counts[$tab->value] }})</span>
            </a>
        @endforeach
    </nav>

    <div class="table-wrap">
        <table class="admin-table">
            <thead><tr>
                <th>{{ __('admin.name') }}</th><th>{{ __('admin.staff.status') }}</th><th>{{ __('admin.groups.title') }}</th>
                <th>{{ __('admin.staff.mfa') }}</th><th>{{ __('admin.staff.last_login') }}</th><th></th>
            </tr></thead>
            <tbody>
                @forelse ($users as $user)
                    <tr @class(['inactive' => ! $user->is_active])>
                        <td>
                            <img class="avatar avatar-xs" src="{{ $user->avatarUrl(40) }}" alt=""> {{ $user->name }} <span class="role-badge">{{ $user->effectiveRole()?->name }}</span>@if ($user->usesDirectory()) <span class="role-badge">🗂 {{ __('admin.staff.directory_badge') }}</span>@endif
                            <div class="muted small">{{ $user->email }}@if ($user->team) · {{ $user->team }}@endif @if ($user->phone) · {{ $user->phone }}@endif</div>
                        </td>
                        <td>@if ($user->is_active){{ __('admin.active') }}@else<span class="muted">{{ __('admin.staff.status_inactive') }}</span>@endif</td>
                        <td>{{ $user->groups->pluck('name')->join(', ') ?: ($user->hasPermission('queue:all') ? __('admin.staff.all_queues') : '–') }}</td>
                        <td>
                            @if (! $user->mfa_enabled)
                                <span class="danger">{{ __('admin.staff.mfa_off') }}</span>
                            @else
                                {{ $user->mfa_method ? __('admin.staff.mfa_methods.'.$user->mfa_method) : __('admin.staff.mfa_pending') }}
                            @endif
                        </td>
                        <td class="small">{{ $user->last_login_at ? \App\Support\LocalTime::format($user->last_login_at) : __('admin.never') }}</td>
                        <td class="row-actions"><a href="{{ route('admin.staff.edit', $user) }}">{{ __('admin.edit') }}</a></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="muted">{{ __('admin.staff.none.'.$role->value) }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $users->links() }}
@endsection
