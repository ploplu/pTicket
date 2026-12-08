@extends('admin.layout')

@section('title', __('admin.nav.portal'))

@section('admin')
    <h1>{{ __('admin.nav.portal') }}</h1>
    <p class="muted">{{ __('admin.portal.intro') }}</p>

    <form method="POST" action="{{ route('admin.portal.update') }}" class="admin-form">
        @csrf
        @method('PUT')

        <section class="card">
            <h2>{{ __('admin.portal.language') }}</h2>
            <x-form.select name="portal_default_locale" :label="__('admin.portal.default_locale')" :value="$values['portal_default_locale']"
                           :options="$locales" :hint="__('admin.portal.default_locale_hint')" />
            <x-form.checkbox name="portal_browser_locale" :label="__('admin.portal.browser_locale')" :checked="$values['portal_browser_locale']" :hint="__('admin.portal.browser_locale_hint')" />
            <p class="small"><a href="{{ route('admin.languages.index') }}">{{ __('admin.settings.portal_languages_link') }}</a></p>
        </section>

        <section class="card">
            <h2>{{ __('admin.settings.webform') }}</h2>
            <p class="muted small">{{ __('admin.settings.webform_intro') }} <a href="{{ route('home') }}">{{ url('/') }}</a></p>
            <x-form.checkbox name="public_portal" :label="__('admin.settings.public_portal')" :checked="$values['public_portal']" :hint="__('admin.settings.public_portal_hint')" />
            <x-form.select name="portal_theme_id" :label="__('admin.settings.portal_theme')" :value="$values['portal_theme_id']" :placeholder="__('admin.settings.portal_theme_default')"
                           :options="$themes->all()" :hint="__('admin.settings.portal_theme_hint')" />

            <div class="field">
                <span class="label">{{ __('admin.settings.portal_topics') }}</span>
                @if ($topics->isEmpty())
                    <div class="alert alert-error small">{{ __('admin.settings.portal_no_topics') }} <a href="{{ route('admin.queues.index') }}">{{ __('admin.nav.queues') }}</a></div>
                @else
                    <div class="tag-list">@foreach ($topics as $topic)<a class="tag" href="{{ route('admin.queues.edit', $topic) }}">{{ $topic->name }}</a>@endforeach</div>
                    <div class="hint">{{ __('admin.settings.portal_topics_hint') }}</div>
                    @foreach ($topics->whereNull('send_mail_account_id') as $topic)
                        <div class="alert alert-error small">{{ __('admin.settings.webform_no_account', ['queue' => $topic->name]) }}</div>
                    @endforeach
                @endif
            </div>

            <x-form.checkbox name="webform_confirm" :label="__('admin.settings.webform_confirm')" :checked="$values['webform_confirm']" :hint="__('admin.settings.webform_confirm_hint')" />
            <x-form.select name="webform_confirm_template" :label="__('admin.settings.webform_template')" :value="$values['webform_confirm_template']"
                           :placeholder="__('admin.settings.webform_template_default')" :options="$templates->all()" :hint="__('admin.settings.webform_template_hint')" />
        </section>

        <section class="card">
            <h2>{{ __('admin.portal.captcha') }}</h2>
            <p class="muted small">{{ __('admin.portal.captcha_intro') }}</p>
            <fieldset class="captcha-forms">
                <legend>{{ __('admin.portal.captcha_forms') }}</legend>
                @php($chosenForms = old('captcha_forms', old('_token') ? [] : $values['captcha_forms']))
                @foreach (\App\Support\Captcha\ProofOfWork::FORMS as $form)
                    <label class="check">
                        <input type="checkbox" name="captcha_forms[]" value="{{ $form }}" @checked(in_array($form, (array) $chosenForms, true))>
                        <span>{{ __('admin.portal.captcha_form.'.$form) }}</span>
                    </label>
                @endforeach
                @error('captcha_forms')<div class="error">{{ $message }}</div>@enderror
                <p class="muted small">{{ __('admin.portal.captcha_not_covered') }}</p>
            </fieldset>
            <x-form.select name="captcha_level" :label="__('admin.portal.captcha_level')" :value="$values['captcha_level']"
                           :options="collect(\App\Support\Captcha\ProofOfWork::LEVELS)->keys()->mapWithKeys(fn ($level) => [$level => __('admin.portal.captcha_levels.'.$level)])->all()"
                           :hint="__('admin.portal.captcha_level_hint')" />
        </section>

        <section class="card">
            <h2>{{ __('admin.settings.portal') }}</h2>
            <x-form.checkbox name="portal_links" :label="__('admin.settings.portal_links')" :checked="$values['portal_links']" :hint="__('admin.settings.portal_links_hint')" />
            <x-form.input name="magic_link_days" type="number" min="1" max="365" :label="__('admin.settings.magic_link_days')" :value="$values['magic_link_days']" />
            @foreach (['portal_link_template', 'portal_login_template'] as $slot)
                <x-form.select :name="$slot" :label="__('admin.settings.'.$slot)" :value="$values[$slot]"
                               :placeholder="__('admin.settings.'.$slot.'_default')" :options="$templates->all()" :hint="__('admin.settings.'.$slot.'_hint')" />
            @endforeach
        </section>

        <div class="actions"><button class="btn" type="submit">{{ __('admin.save') }}</button></div>
    </form>
@endsection
