@extends('admin.layout')

@section('title', __('admin.nav.mail_accounts'))

@section('admin')
    <div class="page-head">
        <h1>{{ __('admin.nav.mail_accounts') }}</h1>
        <span class="row-actions">
            @if ($accounts->contains(fn ($a) => $a->active && $a->imap_host))
                <form method="POST" action="{{ route('admin.mail-accounts.fetch-all') }}" class="inline">
                    @csrf
                    <button class="btn btn-secondary" type="submit" title="{{ __('admin.mail.fetch_all_hint') }}">⟳ {{ __('admin.mail.fetch_all') }}</button>
                </form>
            @endif
            <a class="btn" href="{{ route('admin.mail-accounts.create') }}">{{ __('admin.add') }}</a>
        </span>
    </div>
    <p class="muted">{{ __('admin.mail.intro') }}</p>
    @if (session('fetch_error'))<div class="alert alert-error" role="alert">{{ session('fetch_error') }}</div>@endif

    <div class="table-wrap">
        <table class="admin-table">
            <thead><tr>
                <th>{{ __('admin.name') }}</th><th>{{ __('admin.mail.imap') }}</th><th>{{ __('admin.mail.aliases') }}</th>
                <th>{{ __('admin.mail.default_queue') }}</th><th>{{ __('admin.mail.last_fetch') }}</th><th></th>
            </tr></thead>
            <tbody>
                @forelse ($accounts as $account)
                    <tr @class(['inactive' => ! $account->active])>
                        <td>{{ $account->name }}<div class="muted small">{{ $account->email }}@unless ($account->active) · {{ __('admin.inactive') }}@endunless</div></td>
                        <td class="small">{{ $account->imap_host ?: '–' }}@if ($account->usesOAuth()) · OAuth ({{ ucfirst($account->oauth_provider) }})@endif</td>
                        <td class="small">{{ $account->aliases->pluck('address')->join(', ') ?: '–' }}</td>
                        <td>{{ $account->defaultQueue?->name ?? '–' }}</td>
                        <td class="small">
                            {{ $account->last_fetched_at ? \App\Support\LocalTime::format($account->last_fetched_at) : __('admin.never') }}
                            @if ($account->last_error)<div class="danger">{{ \Illuminate\Support\Str::limit($account->last_error, 120) }}</div>@endif
                        </td>
                        <td class="row-actions">
                            @if ($account->imap_host)
                                <form method="POST" action="{{ route('admin.mail-accounts.fetch', $account) }}" class="inline">
                                    @csrf
                                    <button class="btn-link" type="submit">{{ __('admin.mail.fetch_now') }}</button>
                                </form>
                            @endif
                            <a href="{{ route('admin.mail-accounts.edit', $account) }}">{{ __('admin.edit') }}</a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="muted">{{ __('admin.none_yet') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
