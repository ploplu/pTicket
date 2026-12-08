@extends('admin.layout')

@section('title', __('admin.nav.api_keys'))

@section('admin')
    <h1>{{ __('admin.nav.api_keys') }}</h1>
    <p class="muted">{{ __('admin.api_keys.intro') }}</p>

    @if ($plainKey)
        <div class="alert alert-success" role="status">
            <strong>{{ __('admin.api_keys.copy_now') }}</strong>
            <p class="secret plain-key">{{ $plainKey }}</p>
        </div>
    @endif

    <div class="table-wrap">
        <table class="admin-table">
            <thead><tr>
                <th>{{ __('admin.name') }}</th><th>{{ __('admin.api_keys.prefix') }}</th><th>{{ __('admin.api_keys.acts_as') }}</th>
                <th>{{ __('admin.api_keys.scopes') }}</th><th>{{ __('admin.api_keys.last_used') }}</th><th>{{ __('admin.api_keys.expires') }}</th><th></th>
            </tr></thead>
            <tbody>
                @forelse ($keys as $key)
                    <tr @class(['inactive' => ! $key->isActive()])>
                        <td>{{ $key->name }}</td>
                        <td><code>tk_{{ $key->key_prefix }}_…</code></td>
                        <td>{{ $key->user?->name ?? '–' }}</td>
                        <td class="small">{{ implode(', ', (array) $key->scopes) }}</td>
                        <td class="small">{{ $key->last_used_at ? \App\Support\LocalTime::format($key->last_used_at) : __('admin.never') }}</td>
                        <td class="small">
                            @if ($key->revoked_at)
                                <span class="danger">{{ __('admin.api_keys.revoked_on', ['date' => \App\Support\LocalTime::format($key->revoked_at, 'Y-m-d')]) }}</span>
                            @else
                                {{ $key->expires_at ? \App\Support\LocalTime::format($key->expires_at, 'Y-m-d') : __('admin.api_keys.no_expiry') }}
                            @endif
                        </td>
                        <td class="row-actions">
                            @unless ($key->revoked_at)
                                <form method="POST" action="{{ route('admin.api-keys.revoke', $key) }}" class="inline" data-confirm="{{ __('admin.api_keys.confirm_revoke') }}">
                                    @csrf @method('DELETE')
                                    <button class="btn-link danger" type="submit">{{ __('admin.api_keys.revoke') }}</button>
                                </form>
                            @endunless
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="muted">{{ __('admin.none_yet') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <form method="POST" action="{{ route('admin.api-keys.store') }}" class="card admin-form-narrow">
        @csrf
        <h2>{{ __('admin.api_keys.new') }}</h2>
        <div class="grid-2">
            <x-form.input name="name" :label="__('admin.api_keys.label')" required maxlength="80" placeholder="Webshop" />
            <x-form.select name="user_id" :label="__('admin.api_keys.acts_as')" :value="auth()->id()"
                           :options="$staff->mapWithKeys(fn ($u) => [$u->id => $u->name.' ('.__('admin.user_types.'.$u->type->value).')'])->all()"
                           :hint="__('admin.api_keys.acts_as_hint')" />
            <x-form.input name="days" type="number" min="1" max="3650" :label="__('admin.api_keys.days')" :hint="__('admin.api_keys.days_hint')" />
        </div>
        <span class="label">{{ __('admin.api_keys.scopes') }}</span>
        @foreach (\App\Models\ApiKey::SCOPES as $scope)
            <label class="check"><input type="checkbox" name="scopes[]" value="{{ $scope }}" @checked(in_array($scope, (array) old('scopes', \App\Models\ApiKey::SCOPES), true))> <span><code>{{ $scope }}</code> – {{ __('admin.api_keys.scope_'.str_replace(':', '_', $scope)) }}</span></label>
        @endforeach
        @error('scopes')<div class="error">{{ $message }}</div>@enderror
        <div class="actions"><button class="btn" type="submit">{{ __('admin.api_keys.create') }}</button></div>
    </form>

    @if ($thunderbirdVersion)
        <section class="card admin-form-narrow">
            <h2>{{ __('admin.api_keys.thunderbird') }}</h2>
            <p>{{ __('admin.api_keys.thunderbird_intro') }}</p>
            <p class="muted small">{{ __('admin.api_keys.thunderbird_install') }}</p>
            <div class="actions"><a class="btn" href="{{ route('thunderbird.download') }}">{{ __('admin.api_keys.thunderbird_download', ['version' => $thunderbirdVersion]) }}</a></div>
        </section>
    @endif
@endsection
