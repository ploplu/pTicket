@extends('admin.layout')

@section('title', __('admin.nav.organizations'))

@section('admin')
    <div class="page-head">
        <h1>{{ __('admin.nav.organizations') }}</h1>
        <a class="btn" href="{{ route('admin.organizations.create') }}">{{ __('admin.add') }}</a>
    </div>
    <p class="muted">{{ __('admin.organizations.intro') }}</p>

    <form class="toolbar" method="GET" action="{{ route('admin.organizations.index') }}">
        <label class="sr-only" for="org-q">{{ __('admin.organizations.search') }}</label>
        <input type="search" id="org-q" name="q" value="{{ $search }}" placeholder="{{ __('admin.organizations.search') }}" class="toolbar-search">
        <button class="btn btn-secondary" type="submit">{{ __('tickets.apply') }}</button>
    </form>

    @if ($organizations->isEmpty())
        <p class="card muted">{{ __('admin.none_yet') }}</p>
    @else
        <div class="table-wrap">
            <table class="admin-table">
                <thead><tr><th>{{ __('admin.name') }}</th><th>{{ __('admin.organizations.domains') }}</th><th class="num">{{ __('admin.organizations.members') }}</th><th></th></tr></thead>
                <tbody>
                    @foreach ($organizations as $organization)
                        <tr>
                            <td><strong>{{ $organization->name }}</strong>@if ($organization->shared) <span class="role-badge" title="{{ __('admin.organizations.shared_hint') }}">{{ __('admin.organizations.shared_badge') }}</span>@endif</td>
                            <td class="small">{{ implode(', ', $organization->domainList()) ?: '—' }}</td>
                            <td class="num">{{ $organization->members_count }}</td>
                            <td class="row-actions"><a href="{{ route('admin.organizations.edit', $organization) }}">{{ __('admin.edit') }}</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $organizations->links() }}
    @endif
@endsection
