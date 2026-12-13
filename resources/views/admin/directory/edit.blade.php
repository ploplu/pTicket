@extends('admin.layout')

@section('title', __('admin.nav.sign_in').': '.__('admin.sign_in.tabs.directory'))

@section('admin')
    @include('admin.sign-in._tabs')
    <p class="muted">{{ __('admin.directory.intro') }}</p>

    @unless ($extension)
        <div class="alert alert-error">{{ __('admin.directory.errors.extension') }}</div>
    @endunless

    <form method="POST" class="admin-form" action="{{ route('admin.directory.update') }}">
        @csrf
        @method('PUT')

        <section class="card">
            <x-form.checkbox name="enabled" :label="__('admin.directory.enabled')" :checked="$config['enabled']" :hint="__('admin.directory.enabled_hint', ['count' => $accounts])" />
            <div class="grid-2">
                <x-form.select name="type" :label="__('admin.directory.type')" :value="$config['type']" :options="__('admin.directory.types')"
                               data-presets="{{ json_encode(\App\Auth\Directory\DirectorySettings::PRESETS) }}" :hint="__('admin.directory.type_hint')" />
                <x-form.input name="host" :label="__('admin.directory.host')" :value="$config['host']" maxlength="255" placeholder="dc01.example.local" />
                <x-form.select name="encryption" :label="__('admin.directory.encryption')" :value="$config['encryption']" :options="__('admin.directory.encryptions')" :hint="__('admin.directory.encryption_hint')" />
                <x-form.input name="port" type="number" min="1" max="65535" :label="__('admin.directory.port')" :value="$config['port']" required />
                <x-form.input name="base_dn" :label="__('admin.directory.base_dn')" :value="$config['base_dn']" maxlength="500" placeholder="DC=example,DC=local" :hint="__('admin.directory.base_dn_hint')" />
            </div>
        </section>

        <section class="card">
            <h2>{{ __('admin.directory.service_account') }}</h2>
            <p class="muted small">{{ __('admin.directory.service_account_hint') }}</p>
            <div class="grid-2">
                <x-form.input name="bind_dn" :label="__('admin.directory.bind_dn')" :value="$config['bind_dn']" maxlength="500" placeholder="CN=helpdesk-svc,OU=Service,DC=example,DC=local" autocomplete="off" />
                <x-form.input name="bind_password" type="password" :label="__('admin.directory.bind_password')" autocomplete="new-password" :hint="$hasBindPassword ? __('admin.secret_kept') : null" />
            </div>
            @if ($hasBindPassword)
                <x-form.checkbox name="clear_bind_password" :label="__('admin.directory.clear_bind_password')" />
            @endif
        </section>

        <section class="card">
            <h2>{{ __('admin.directory.attributes') }}</h2>
            <div class="grid-2">
                <x-form.input name="user_filter" :label="__('admin.directory.user_filter')" :value="$config['user_filter']" required maxlength="500" class="mono" />
                <x-form.input name="login_attribute" :label="__('admin.directory.login_attribute')" :value="$config['login_attribute']" required maxlength="64" :hint="__('admin.directory.login_attribute_hint')" />
                <x-form.input name="email_attribute" :label="__('admin.directory.email_attribute')" :value="$config['email_attribute']" required maxlength="64" />
                <x-form.input name="name_attribute" :label="__('admin.directory.name_attribute')" :value="$config['name_attribute']" required maxlength="64" />
            </div>
        </section>

        <section class="card">
            <h2>{{ __('admin.directory.mappings') }}</h2>
            <p class="muted small">{{ __('admin.directory.mappings_hint') }}</p>
            @error('mappings')<div class="error">{{ $message }}</div>@enderror
            @foreach ($mappings as $i => $mapping)
                <fieldset class="action-box">
                    <legend class="sr-only">{{ __('admin.directory.mapping') }} {{ $i + 1 }}</legend>
                    <div class="grid-2">
                        <div class="field">
                            <label for="m{{ $i }}-dn">{{ __('admin.directory.group_dn') }}</label>
                            <input id="m{{ $i }}-dn" type="text" name="mappings[{{ $i }}][group_dn]" value="{{ $mapping['group_dn'] ?? '' }}" maxlength="500" placeholder="CN=Helpdesk-Agents,OU=Groups,DC=example,DC=local">
                        </div>
                        <div class="field">
                            <label for="m{{ $i }}-role">{{ __('admin.staff.role') }}</label>
                            <select id="m{{ $i }}-role" name="mappings[{{ $i }}][role_id]">
                                <option value="">–</option>
                                @foreach ($roles as $id => $name)<option value="{{ $id }}" @selected((int) ($mapping['role_id'] ?? 0) === $id)>{{ $name }}</option>@endforeach
                            </select>
                            @error("mappings.{$i}.role_id")<div class="error">{{ $message }}</div>@enderror
                        </div>
                    </div>
                    @if ($groups->isNotEmpty())
                        <div class="field">
                            <span class="label">{{ __('admin.directory.helpdesk_groups') }}</span>
                            <div class="check-row">
                                @foreach ($groups as $group)
                                    <label class="check"><input type="checkbox" name="mappings[{{ $i }}][group_ids][]" value="{{ $group->id }}" @checked(in_array($group->id, array_map('intval', $mapping['group_ids'] ?? []), true))> <span>{{ $group->icon }} {{ $group->name }}</span></label>
                                @endforeach
                            </div>
                        </div>
                    @endif
                </fieldset>
            @endforeach
        </section>

        <div class="actions">
            <button class="btn" type="submit">{{ __('admin.save') }}</button>
        </div>
    </form>

    <form method="POST" class="card admin-form" action="{{ route('admin.directory.test') }}">
        @csrf
        <h2>{{ __('admin.directory.test') }}</h2>
        <p class="muted small">{{ __('admin.directory.test_hint') }}</p>
        @error('test')<div class="alert alert-error">{{ $message }}</div>@enderror
        @if (session('directory_test'))
            <div class="alert alert-success">@foreach (session('directory_test') as $line)<div>{{ $line }}</div>@endforeach</div>
        @endif
        <div class="grid-2">
            <x-form.input name="test_login" :label="__('admin.directory.test_login')" autocomplete="off" />
            <x-form.input name="test_password" type="password" :label="__('admin.directory.test_password')" autocomplete="new-password" />
        </div>
        <div class="actions"><button class="btn btn-secondary" type="submit">{{ __('admin.directory.test_button') }}</button></div>
    </form>
@endsection
