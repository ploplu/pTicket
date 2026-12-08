@extends('admin.layout')

@section('title', __('admin.nav.fields'))

@section('admin')
    <h1>{{ $field->exists ? $field->label : __('admin.fields.new') }}</h1>

    <form method="POST" class="card admin-form-narrow"
          action="{{ $field->exists ? route('admin.fields.update', $field) : route('admin.fields.store') }}">
        @csrf
        @if ($field->exists) @method('PUT') @endif

        <div class="grid-2">
            <x-form.input name="label" :label="__('admin.fields.label')" :value="$field->label" required maxlength="80" />
            <x-form.input name="key" :label="__('admin.fields.key')" :value="$field->key" required maxlength="40" pattern="[a-z][a-z0-9_]*" :hint="__('admin.fields.key_hint')" />
            <x-form.select name="type" :label="__('admin.fields.type')" :value="$field->type"
                           :options="collect(\App\Models\CustomField::TYPES)->mapWithKeys(fn ($t) => [$t => __('admin.fields.types.'.$t)])->all()" />
            <x-form.select name="queue_id" :label="__('admin.fields.scope')" :value="$field->queue_id" :placeholder="__('admin.fields.global')"
                           :options="$queues->mapWithKeys(fn ($q) => [$q->id => str_repeat('· ', $q->depth).$q->name])->all()" :hint="__('admin.fields.scope_hint')" />
        </div>
        <div data-show-when="type=select">
            <x-form.textarea name="options" :label="__('admin.fields.options')" :value="implode(PHP_EOL, (array) $field->options)" rows="4" :hint="__('admin.fields.options_hint')" />
        </div>
        <x-form.input name="position" type="number" min="0" :label="__('admin.position')" :value="$field->position" />
        <x-form.checkbox name="required" :label="__('admin.fields.required')" :checked="$field->required" />
        <x-form.checkbox name="active" :label="__('admin.active')" :checked="$field->exists ? $field->active : true" />

        <div class="actions">
            <a class="btn btn-secondary" href="{{ route('admin.fields.index') }}">{{ __('admin.cancel') }}</a>
            <button class="btn" type="submit">{{ __('admin.save') }}</button>
        </div>
    </form>
@endsection
