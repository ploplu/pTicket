@extends('admin.layout')

@section('title', __('admin.nav.settings'))

@section('admin')
    <h1>{{ __('admin.nav.settings') }}</h1>
    <p class="muted">{{ __('admin.settings.portal_moved') }} <a href="{{ route('admin.portal.edit') }}">{{ __('admin.nav.portal') }} →</a></p>

    @php
        $queueOptions = $queues->mapWithKeys(fn ($q) => [$q->id => str_repeat('· ', $q->depth).$q->name])->all();
        $targetOptions = ['default' => __('admin.settings.target_default'), 'trash' => __('admin.settings.target_trash')]
            + collect($queueOptions)->mapWithKeys(fn ($label, $id) => [(string) $id => __('admin.settings.target_queue', ['queue' => $label])])->all();
    @endphp

    <form method="POST" action="{{ route('admin.settings.update') }}" enctype="multipart/form-data" class="admin-form">
        @csrf
        @method('PUT')

        <section class="card">
            <h2>{{ __('admin.settings.general') }}</h2>
            <div class="grid-2">
                <x-form.input name="app_name" :label="__('admin.settings.app_name')" :value="$values['app_name']" required maxlength="60" />
                <x-form.select name="timezone" :label="__('admin.settings.timezone')" :value="$values['timezone']"
                               :options="array_combine(timezone_identifiers_list(), timezone_identifiers_list())" />
            </div>
            <div class="logo-row">
                <img src="{{ app(\App\Support\Branding::class)->logoUrl() }}" alt="" class="logo-preview">
                <div class="logo-fields">
                    <x-form.input name="logo" type="file" :label="__('admin.settings.logo')" accept="image/png,image/jpeg" :hint="__('admin.settings.logo_hint')" />
                    @if ($hasLogo)
                        <x-form.checkbox name="remove_logo" :label="__('admin.settings.remove_logo')" />
                    @endif
                </div>
            </div>
            <x-form.checkbox name="maintenance_mode" :label="__('admin.settings.maintenance')" :checked="$values['maintenance_mode']" :hint="__('admin.settings.maintenance_hint')" />
        </section>

        <section class="card">
            <h2>{{ __('admin.settings.security') }}</h2>
            <x-form.input name="mfa_remember_days" type="number" min="0" max="90" :label="__('admin.settings.mfa_remember_days')"
                          :value="$values['mfa_remember_days']" :hint="__('admin.settings.mfa_remember_hint')" />

            <h3>{{ __('admin.settings.geo') }}</h3>
            @unless ($geoDatabase)
                <p class="alert alert-error small">{{ __('admin.settings.geo_no_database') }}</p>
            @endunless
            <div class="grid-2">
                <x-form.select name="geo_mode" :label="__('admin.settings.geo_mode')" :value="$values['geo_mode']"
                               :options="['off' => __('admin.settings.geo_off'), 'allow' => __('admin.settings.geo_allow'), 'deny' => __('admin.settings.geo_deny')]" />
                <x-form.input name="geo_countries" :label="__('admin.settings.geo_countries')" :value="$values['geo_countries']" :hint="__('admin.settings.geo_countries_hint')" />
            </div>
            <x-form.textarea name="geo_ip_allowlist" :label="__('admin.settings.geo_allowlist')" :value="$values['geo_ip_allowlist']" rows="3"
                             :hint="__('admin.settings.geo_allowlist_hint', ['ip' => request()->ip()])" />
            <x-form.checkbox name="geo_allow_unknown" :label="__('admin.settings.geo_allow_unknown')" :checked="$values['geo_allow_unknown']" :hint="__('admin.settings.geo_allow_unknown_hint')" />
        </section>

        <section class="card">
            <h2>{{ __('admin.settings.routing') }}</h2>
            <x-form.select name="default_queue_id" :label="__('admin.settings.default_queue')" :value="$values['default_queue_id']"
                           :options="$queueOptions" :placeholder="__('admin.settings.first_queue')" :hint="__('admin.settings.default_queue_hint')" />
            <div class="grid-2">
                <x-form.select name="prefilter_spam_target" :label="__('admin.settings.spam_target')" :value="$values['prefilter_spam_target']" :options="$targetOptions" />
                <x-form.select name="prefilter_newsletter_target" :label="__('admin.settings.newsletter_target')" :value="$values['prefilter_newsletter_target']" :options="$targetOptions" />
            </div>
        </section>

        <div class="actions"><button class="btn" type="submit">{{ __('admin.save') }}</button></div>
    </form>
@endsection
