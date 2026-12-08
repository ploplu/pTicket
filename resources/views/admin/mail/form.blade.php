@extends('admin.layout')

@section('title', __('admin.nav.mail_accounts'))

@section('admin')
    <h1>{{ $account->exists ? $account->name : __('admin.mail.new') }}</h1>

    @php
        $encryptions = ['ssl' => __('admin.mail.enc_ssl'), 'tls' => __('admin.mail.enc_tls'), 'starttls' => __('admin.mail.enc_starttls')];
        $queueOptions = $queues->mapWithKeys(fn ($q) => [$q->id => str_repeat('· ', $q->depth).$q->name])->all();
        $hasSecret = fn (string $key) => filled($account->credential($key));
    @endphp

    @error('test')<div class="alert alert-error">{{ $message }}</div>@enderror
    @if ($account->last_error)
        <div class="alert alert-error">{{ __('admin.mail.last_error') }}: {{ $account->last_error }}</div>
    @endif

    <form method="POST" class="admin-form" autocomplete="off"
          action="{{ $account->exists ? route('admin.mail-accounts.update', $account) : route('admin.mail-accounts.store') }}">
        @csrf
        @if ($account->exists) @method('PUT') @endif

        <section class="card">
            <div class="grid-2">
                <x-form.input name="name" :label="__('admin.name')" :value="$account->name" required maxlength="80" />
                <x-form.input name="email" type="email" :label="__('admin.mail.address')" :value="$account->email" required :hint="__('admin.mail.address_hint')" />
                <x-form.select name="default_queue_id" :label="__('admin.mail.default_queue')" :value="$account->default_queue_id" :options="$queueOptions" :placeholder="__('admin.settings.first_queue')" />
                <x-form.input name="fetch_schedule" :label="__('admin.mail.schedule')" :value="$account->fetch_schedule" required :hint="__('admin.mail.schedule_hint')" />
            </div>
            <x-form.checkbox name="active" :label="__('admin.mail.active')" :checked="$account->active" :hint="__('admin.mail.active_hint')" />
            <x-form.checkbox name="leave_on_server" :label="__('admin.mail.leave_on_server')" :checked="$account->leave_on_server" :hint="__('admin.mail.leave_hint')" />
        </section>

        <section class="card">
            <h2>{{ __('admin.mail.authentication') }}</h2>
            <x-form.select name="auth_type" :label="__('admin.mail.auth_type')" :value="$account->auth_type"
                           :options="['password' => __('admin.mail.auth_password'), 'oauth' => __('admin.mail.auth_oauth')]" />
            <div data-show-when="auth_type=password">
                <x-form.input name="password" type="password" :label="__('admin.mail.password')" autocomplete="new-password"
                              :hint="$hasSecret('password') ? __('admin.secret_kept') : __('admin.mail.password_hint')" />
            </div>
            <div data-show-when="auth_type=oauth">
                <div class="grid-2">
                    <x-form.select name="oauth_provider" :label="__('admin.mail.provider')" :value="$account->oauth_provider" :placeholder="'–'"
                                   :options="['microsoft' => 'Microsoft 365', 'google' => 'Google Workspace / Gmail']" />
                    <x-form.input name="tenant" :label="__('admin.mail.tenant')" :value="$account->credential('tenant')" :hint="__('admin.mail.tenant_hint')" />
                    <x-form.input name="client_id" :label="__('admin.mail.client_id')" :value="$account->credential('client_id')" />
                    <x-form.input name="client_secret" type="password" :label="__('admin.mail.client_secret')" autocomplete="new-password"
                                  :hint="$hasSecret('client_secret') ? __('admin.secret_kept') : null" />
                </div>
                <p class="muted small">{{ __('admin.mail.oauth_shared_hint') }}</p>
                <p class="muted small">{{ __('admin.mail.redirect_uri') }} <code class="secret">{{ $callbackUrl }}</code></p>
                @if ($account->exists && $account->usesOAuth())
                    <p class="small">
                        {{ $hasSecret('refresh_token') ? '✔ '.__('admin.mail.oauth_connected') : '✖ '.__('admin.mail.oauth_not_connected') }}
                    </p>
                @endif
            </div>
        </section>

        <div class="dash-grid">
            <section class="card">
                <h2>{{ __('admin.mail.imap') }}</h2>
                <x-form.input name="imap_host" :label="__('admin.mail.host')" :value="$account->imap_host" placeholder="imap.example.com" />
                <div class="grid-2">
                    <x-form.input name="imap_port" type="number" min="1" max="65535" :label="__('admin.mail.port')" :value="$account->imap_port" />
                    <x-form.select name="imap_encryption" :label="__('admin.mail.encryption')" :value="$account->imap_encryption" :options="$encryptions" />
                </div>
                <x-form.input name="imap_username" :label="__('admin.mail.username')" :value="$account->imap_username" :hint="__('admin.mail.username_hint')" />
                <x-form.input name="imap_folder" :label="__('admin.mail.folder')" :value="$account->imap_folder" required />
            </section>

            <section class="card">
                <h2>{{ __('admin.mail.smtp') }}</h2>
                <x-form.input name="smtp_host" :label="__('admin.mail.host')" :value="$account->smtp_host" placeholder="smtp.example.com" :hint="__('admin.mail.smtp_hint')" />
                <div class="grid-2">
                    <x-form.input name="smtp_port" type="number" min="1" max="65535" :label="__('admin.mail.port')" :value="$account->smtp_port" />
                    <x-form.select name="smtp_encryption" :label="__('admin.mail.encryption')" :value="$account->smtp_encryption" :options="$encryptions" />
                </div>
                <x-form.input name="smtp_username" :label="__('admin.mail.username')" :value="$account->smtp_username" :hint="__('admin.mail.username_hint')" />
            </section>
        </div>

        <section class="card">
            <x-form.textarea name="footer" :label="__('admin.mail.footer')" :value="$account->footer" rows="4" :hint="__('admin.mail.footer_hint')" />
            @include('admin._placeholders')
        </section>

        <div class="actions">
            <a class="btn btn-secondary" href="{{ route('admin.mail-accounts.index') }}">{{ __('admin.cancel') }}</a>
            <button class="btn" type="submit">{{ __('admin.save') }}</button>
        </div>
    </form>

    @if ($account->exists)
        <section class="card">
            <h2>{{ __('admin.mail.connection') }}</h2>
            @if (session('fetch_error'))<div class="alert alert-error" role="alert">{{ session('fetch_error') }}</div>@endif
            <div class="inline-form">
                <form method="POST" action="{{ route('admin.mail-accounts.test', $account) }}" class="inline">
                    @csrf
                    <button class="btn btn-secondary" type="submit" @disabled(! $account->imap_host)>{{ __('admin.mail.test') }}</button>
                </form>
                <form method="POST" action="{{ route('admin.mail-accounts.fetch', $account) }}" class="inline">
                    @csrf
                    <button class="btn btn-secondary" type="submit" @disabled(! $account->imap_host) title="{{ __('admin.mail.fetch_hint') }}">⟳ {{ __('admin.mail.fetch_now') }}</button>
                </form>
                @if ($account->usesOAuth() && $account->oauth_provider && $account->credential('client_id'))
                    <a class="btn btn-secondary" href="{{ route('mail.oauth.redirect', $account) }}">{{ $hasSecret('refresh_token') ? __('admin.mail.oauth_reconnect') : __('admin.mail.oauth_connect') }}</a>
                @endif
            </div>
            <p class="muted small">{{ __('admin.mail.test_hint') }}</p>

            <label for="smtp-test-to" class="smtp-test small">{{ __('admin.mail.smtp_test_to') }}</label>
            <form method="POST" action="{{ route('admin.mail-accounts.test-smtp', $account) }}" class="inline-form">
                @csrf
                <input type="email" id="smtp-test-to" name="test_to" value="{{ old('test_to', auth()->user()->email) }}" maxlength="255" @disabled(! $account->smtp_host)>
                <button class="btn btn-secondary" type="submit" @disabled(! $account->smtp_host)>{{ __('admin.mail.smtp_test') }}</button>
            </form>
            <p class="muted small">{{ $account->smtp_host ? __('admin.mail.smtp_test_hint', ['email' => $account->email]) : __('admin.mail.smtp_test_no_server') }}</p>
        </section>

        <section class="card">
            <h2>{{ __('admin.mail.aliases') }}</h2>
            <p class="muted small">{{ __('admin.mail.aliases_hint') }}</p>
            @foreach ($account->aliases as $alias)
                <div class="list-row list-row-split">
                    <span>{{ $alias->address }} → {{ $alias->queue?->name ?? __('admin.mail.alias_default') }}</span>
                    <form method="POST" action="{{ route('admin.mail-accounts.aliases.destroy', [$account, $alias]) }}" class="inline">
                        @csrf @method('DELETE')
                        <button class="btn-link danger" type="submit">{{ __('admin.delete') }}</button>
                    </form>
                </div>
            @endforeach
            <form method="POST" action="{{ route('admin.mail-accounts.aliases.store', $account) }}" class="inline-form alias-form">
                @csrf
                <input type="email" name="address" placeholder="sales@example.com" required aria-label="{{ __('admin.mail.alias_address') }}">
                <select name="queue_id" aria-label="{{ __('admin.mail.alias_queue') }}">
                    <option value="">{{ __('admin.mail.alias_default') }}</option>
                    @foreach ($queueOptions as $id => $label)
                        <option value="{{ $id }}">{{ $label }}</option>
                    @endforeach
                </select>
                <button class="btn btn-secondary" type="submit">{{ __('admin.mail.add_alias') }}</button>
            </form>
            @error('address')<div class="error">{{ $message }}</div>@enderror
        </section>

        <form method="POST" action="{{ route('admin.mail-accounts.destroy', $account) }}" class="danger-zone" data-confirm="{{ __('admin.mail.confirm_delete') }}">
            @csrf @method('DELETE')
            <button class="btn-link danger" type="submit">{{ __('admin.mail.delete') }}</button>
        </form>
    @endif
@endsection
