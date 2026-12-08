@extends('admin.layout')

@section('title', __('admin.nav.text_modules'))

@section('admin')
    <h1>{{ $module->exists ? $module->name : __('admin.text_modules.new') }}</h1>

    <form method="POST" class="card admin-form-narrow" action="{{ $module->exists ? route('admin.text-modules.update', $module) : route('admin.text-modules.store') }}">
        @csrf
        @if ($module->exists) @method('PUT') @endif

        <div class="grid-2">
            <x-form.input name="name" :label="__('admin.name')" :value="$module->name" required maxlength="80" />
            <x-form.input name="keyword" :label="__('admin.text_modules.keyword')" :value="$module->keyword" required maxlength="40" :hint="__('admin.text_modules.keyword_hint')" />
        </div>
        <x-form.textarea name="body" :label="__('admin.templates.body')" :value="$module->body" rows="10" required :hint="__('admin.text_modules.body_hint')" />
        @include('admin._placeholders', ['insertTarget' => 'f-body'])
        <x-form.select name="queue_id" :label="__('tickets.queue')" :value="$module->queue_id" :placeholder="__('admin.text_modules.all_queues')"
                       :options="$queues->mapWithKeys(fn ($q) => [$q->id => str_repeat('· ', $q->depth).$q->name])->all()" :hint="__('admin.text_modules.queue_hint')" />
        <x-form.checkbox name="active" :label="__('admin.active')" :checked="$module->exists ? $module->active : true" />

        <div class="actions">
            <a class="btn btn-secondary" href="{{ route('admin.text-modules.index') }}">{{ __('admin.cancel') }}</a>
            <button class="btn" type="submit">{{ __('admin.save') }}</button>
        </div>
    </form>
@endsection
