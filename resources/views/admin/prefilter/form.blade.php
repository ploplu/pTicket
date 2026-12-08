@extends('admin.layout')

@section('title', __('admin.nav.prefilter'))

@section('admin')
    <h1>{{ $rule->exists ? $rule->name : __('admin.prefilter.new') }}</h1>

    <form method="POST" class="card admin-form-narrow"
          action="{{ $rule->exists ? route('admin.prefilter.update', $rule) : route('admin.prefilter.store') }}">
        @csrf
        @if ($rule->exists) @method('PUT') @endif

        <x-form.input name="name" :label="__('admin.name')" :value="$rule->name" required maxlength="80" />
        <x-form.select name="mail_account_id" :label="__('admin.prefilter.account')" :value="$rule->mail_account_id"
                       :placeholder="__('admin.prefilter.all_accounts')" :options="$accounts->all()" />

        <h2>{{ __('admin.prefilter.when') }}</h2>
        <div class="grid-2">
            <x-form.select name="match_field" :label="__('admin.prefilter.field')" :value="$rule->match_field"
                           :options="collect(\App\Models\PrefilterRule::FIELDS)->mapWithKeys(fn ($f) => [$f => __('admin.prefilter.fields.'.$f)])->all()" />
            <div data-show-when="match_field=header">
                <x-form.input name="header_name" :label="__('admin.prefilter.header_name')" :value="$rule->header_name" placeholder="X-Mailer" />
            </div>
            <x-form.select name="match_type" :label="__('admin.prefilter.match_type')" :value="$rule->match_type ?? 'exact'"
                           :options="collect(\App\Models\PrefilterRule::MATCH_TYPES)->mapWithKeys(fn ($t) => [$t => __('admin.prefilter.types.'.$t)])->all()" />
            <x-form.input name="pattern" :label="__('admin.prefilter.pattern')" :value="$rule->pattern" required maxlength="255" :hint="__('admin.prefilter.pattern_hint')" />
        </div>

        <h2>{{ __('admin.prefilter.then') }}</h2>
        <div class="grid-2">
            <x-form.select name="action" :label="__('admin.prefilter.action')" :value="$rule->action"
                           :options="collect(\App\Models\PrefilterRule::ACTIONS)->mapWithKeys(fn ($a) => [$a => __('admin.prefilter.actions.'.$a)])->all()" />
            <div data-show-when="action=queue">
                <x-form.select name="target_queue_id" :label="__('admin.prefilter.target_queue')" :value="$rule->target_queue_id" :placeholder="'–'"
                               :options="$queues->mapWithKeys(fn ($q) => [$q->id => str_repeat('· ', $q->depth).$q->name])->all()" />
            </div>
            <div data-show-when="action=classify">
                <x-form.select name="classification" :label="__('admin.customers.classification')" :value="$rule->classification" :placeholder="'–'"
                               :options="collect(\App\Enums\UserClassification::cases())->mapWithKeys(fn ($c) => [$c->value => __('admin.classifications.'.$c->value)])->all()" />
            </div>
        </div>
        <div class="field">
            <label for="f-tags">{{ __('admin.prefilter.tags') }}</label>
            <input type="text" id="f-tags" name="tags" value="{{ old('tags', implode(', ', (array) $rule->tags)) }}" list="tag-names" autocomplete="off"
                   maxlength="2000" data-tag-input data-remove-label="{{ __('tickets.tag_remove') }}" placeholder="{{ __('tickets.tags_placeholder') }}" aria-describedby="f-tags-hint">
            <div class="hint" id="f-tags-hint">{{ __('admin.prefilter.tags_hint') }}</div>
            <datalist id="tag-names">@foreach ($tagNames as $name)<option value="{{ $name }}"></option>@endforeach</datalist>
            @error('tags')<div class="error">{{ $message }}</div>@enderror
        </div>
        <x-form.checkbox name="stop_processing" :label="__('admin.prefilter.stop')" :checked="$rule->exists ? $rule->stop_processing : true" :hint="__('admin.prefilter.stop_hint')" />
        <x-form.checkbox name="active" :label="__('admin.active')" :checked="$rule->exists ? $rule->active : true" />

        <div class="actions">
            <a class="btn btn-secondary" href="{{ route('admin.prefilter.index') }}">{{ __('admin.cancel') }}</a>
            <button class="btn" type="submit">{{ __('admin.save') }}</button>
        </div>
    </form>
@endsection
