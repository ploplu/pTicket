@extends('admin.layout')

@section('title', __('admin.nav.staff'))

@section('admin')
    <h1>{{ $user->exists ? $user->name : __('admin.staff.new') }}</h1>

    @php($memberOf = array_map('intval', (array) old('groups', $user->exists ? $user->groups->pluck('id')->all() : [])))

    <form method="POST" class="admin-form"
          action="{{ $user->exists ? route('admin.staff.update', $user) : route('admin.staff.store') }}">
        @csrf
        @if ($user->exists) @method('PUT') @endif

        @if ($user->usesDirectory())
            <p class="alert alert-warning">{{ __('admin.staff.directory_account', ['login' => $user->directory_username]) }}</p>
        @endif
        <section class="card">
            <div class="grid-2">
                <x-form.input name="name" :label="__('admin.staff.display_name')" :value="$user->name" required maxlength="100" />
                <x-form.input name="email" type="email" :label="__('admin.email')" :value="$user->email" required />
                <x-form.input name="team" :label="__('admin.staff.team')" :value="$user->team" maxlength="100" :hint="__('admin.staff.team_hint')" />
                <x-form.input name="phone" type="tel" :label="__('admin.staff.phone')" :value="$user->phone" maxlength="40" autocomplete="off" :hint="__('admin.staff.phone_hint')" />
                <x-form.select name="role_id" :label="__('admin.staff.role')" :value="$user->effectiveRole()?->id"
                               :options="$roles->pluck('name', 'id')->all()" :hint="__('admin.staff.role_hint')" />
                <x-form.select name="avatar_mode" :label="__('admin.staff.avatar')" :value="$user->avatar_mode ?? 'gravatar'"
                               :options="['gravatar' => __('admin.staff.avatar_gravatar'), 'initials' => __('admin.staff.avatar_initials')]" />
            </div>
            <x-form.checkbox name="is_active" :label="__('admin.active')" :checked="$user->exists ? $user->is_active : true" :hint="__('admin.staff.active_hint')" />
        </section>

        <section class="card">
            <h2>{{ __('admin.groups.title') }}</h2>
            <p class="muted small">{{ __('admin.staff.groups_hint') }}</p>
            @forelse ($groups as $group)
                <label class="check"><input type="checkbox" name="groups[]" value="{{ $group->id }}" @checked(in_array($group->id, $memberOf, true))> <span>{{ $group->icon }} {{ $group->name }}</span></label>
            @empty
                <p class="muted">{{ __('admin.staff.no_groups') }}</p>
            @endforelse
        </section>

        <section class="card">
            <h2>{{ __('admin.staff.sign_in') }}</h2>
            <x-form.checkbox name="mfa_enabled" :label="__('admin.staff.mfa_enabled')" :checked="$user->exists ? $user->mfa_enabled : true" :hint="__('admin.staff.mfa_enabled_hint')" />
            <x-form.input name="mfa_remember_days" type="number" min="0" max="90" :label="__('admin.settings.mfa_remember_days')" :value="$user->mfa_remember_days" :hint="__('admin.settings.mfa_remember_hint')" />
            @unless ($user->usesDirectory())
            <div class="grid-2">
                <x-form.input name="password" type="password" :label="$user->exists ? __('admin.staff.new_password') : __('admin.staff.password')" autocomplete="new-password" :hint="__('admin.staff.password_hint')" />
                <x-form.input name="password_confirmation" type="password" :label="__('admin.staff.password_confirmation')" autocomplete="new-password" />
            </div>
            @endunless
            @unless ($user->exists)
                <x-form.checkbox name="send_link" :label="__('admin.staff.send_link')" :checked="true" :hint="__('admin.staff.send_link_hint')" />
            @endunless
        </section>

        <div class="actions">
            <a class="btn btn-secondary" href="{{ route('admin.staff.index') }}">{{ __('admin.cancel') }}</a>
            <button class="btn" type="submit">{{ __('admin.save') }}</button>
        </div>
    </form>

    @if ($user->exists)
        <section class="card">
            <h2>{{ __('admin.staff.actions') }}</h2>
            <div class="inline-form">
                @unless ($user->usesDirectory())
                <form method="POST" action="{{ route('admin.staff.password-link', $user) }}" class="inline">
                    @csrf
                    <button class="btn btn-secondary" type="submit">{{ __('admin.staff.send_reset_link') }}</button>
                </form>
                @endunless
                <form method="POST" action="{{ route('admin.staff.reset-mfa', $user) }}" class="inline" data-confirm="{{ __('admin.staff.confirm_reset_mfa') }}">
                    @csrf
                    <button class="btn btn-secondary" type="submit">{{ __('admin.staff.reset_mfa') }}</button>
                </form>
            </div>
            <p class="muted small">{{ __('admin.staff.reset_mfa_hint') }}</p>
        </section>

        @if ($user->microsoft_oid || $microsoftEnabled)
            <section class="card">
                <h2>{{ __('admin.nav.microsoft') }}</h2>
                @if ($user->microsoft_oid)
                    <form method="POST" action="{{ route('admin.staff.microsoft-unlink', $user) }}" class="inline-form" data-confirm="{{ __('admin.microsoft.unlink_confirm') }}">
                        @csrf @method('DELETE')
                        <span>✔ {{ __('admin.microsoft.linked') }}</span>
                        <button class="btn btn-secondary btn-sm" type="submit">{{ __('admin.microsoft.unlink') }}</button>
                    </form>
                @else
                    <p class="muted small">{{ __('admin.microsoft.not_linked', ['email' => $user->email]) }}</p>
                @endif
            </section>
        @endif
    @endif
@endsection
