@extends('admin.layout')

@section('title', __('admin.nav.sign_in').': '.__('admin.sign_in.tabs.microsoft'))

@section('admin')
    @include('admin.sign-in._tabs')
    <p class="muted">{{ __('admin.microsoft.intro') }}</p>

    <form method="POST" class="admin-form" action="{{ route('admin.microsoft.update') }}">
        @csrf
        @method('PUT')

        <section class="card">
            <x-form.checkbox name="enabled" :label="__('admin.microsoft.enabled')" :checked="$config['enabled']" :hint="__('admin.microsoft.enabled_hint', ['count' => $linked])" />
            @error('enabled')<div class="error">{{ $message }}</div>@enderror
        </section>

        <section class="card">
            <h2>{{ __('admin.microsoft.setup') }}</h2>
            <ol class="small">
                @foreach (__('admin.microsoft.setup_steps') as $step)
                    <li>{{ $step }}</li>
                @endforeach
            </ol>
            <p class="small">{{ __('admin.microsoft.redirect_uri') }}: <code class="secret">{{ $redirectUri }}</code></p>

            <div class="grid-2">
                <x-form.input name="tenant_id" :label="__('admin.microsoft.tenant_id')" :value="$config['tenant_id']" maxlength="36" class="mono" autocomplete="off" spellcheck="false" :hint="__('admin.microsoft.tenant_hint')" />
                <x-form.input name="client_id" :label="__('admin.microsoft.client_id')" :value="$config['client_id']" maxlength="36" class="mono" autocomplete="off" spellcheck="false" />
                <x-form.input name="client_secret" type="password" :label="__('admin.microsoft.client_secret')" autocomplete="new-password"
                              :hint="($hasSecret ? __('admin.secret_kept').' ' : '').__('admin.microsoft.secret_hint')" />
            </div>
        </section>

        <section class="card">
            <h2>{{ __('admin.microsoft.groups') }}</h2>
            <p class="muted small">{{ __('admin.microsoft.groups_hint', ['max' => \App\Auth\Microsoft\MicrosoftSettings::MAX_GROUPS]) }}</p>
            @error('groups')<div class="error">{{ $message }}</div>@enderror
            @foreach ($groups as $i => $group)
                <div class="grid-2">
                    <div class="field">
                        <label for="g{{ $i }}-id">{{ __('admin.microsoft.group_id') }}</label>
                        <input id="g{{ $i }}-id" type="text" class="mono" name="groups[{{ $i }}][id]" value="{{ $group['id'] ?? '' }}" maxlength="36"
                               placeholder="00000000-0000-0000-0000-000000000000" autocomplete="off" spellcheck="false" @error("groups.{$i}.id") aria-invalid="true" @enderror>
                        @error("groups.{$i}.id")<div class="error">{{ $message }}</div>@enderror
                    </div>
                    <div class="field">
                        <label for="g{{ $i }}-name">{{ __('admin.microsoft.group_name') }}</label>
                        <input id="g{{ $i }}-name" type="text" name="groups[{{ $i }}][name]" value="{{ $group['name'] ?? '' }}" maxlength="100">
                    </div>
                </div>
            @endforeach
            <p class="muted small">{{ count(array_filter(array_column($groups, 'id'))) ? __('admin.microsoft.groups_on') : __('admin.microsoft.groups_off') }}</p>
        </section>

        <div class="actions">
            <button class="btn" type="submit">{{ __('admin.save') }}</button>
        </div>
    </form>
@endsection
