@extends('admin.layout')

@section('title', __('admin.nav.types'))

@section('admin')
    <h1>{{ $type->exists ? $type->name : __('admin.types.new') }}</h1>

    <form method="POST" class="card admin-form-narrow" action="{{ $type->exists ? route('admin.types.update', $type) : route('admin.types.store') }}">
        @csrf
        @if ($type->exists) @method('PUT') @endif

        <div class="grid-2">
            <x-form.input name="name" :label="__('admin.name')" :value="$type->name" required maxlength="60" />
            <x-form.input name="icon" :label="__('admin.icon')" :value="$type->icon" maxlength="8" :hint="__('admin.icon_hint')" />
            <x-form.input name="slug" :label="__('admin.types.slug')" :value="$type->slug" maxlength="60" :hint="__('admin.types.slug_hint')" />
            <x-form.input name="position" type="number" min="0" :label="__('admin.position')" :value="$type->position" required />
        </div>
        <x-form.checkbox name="active" :label="__('admin.active')" :checked="$type->exists ? $type->active : true" :hint="__('admin.types.active_hint')" />
        <x-form.checkbox name="is_default" :label="__('admin.types.is_default')" :checked="$type->is_default" :hint="__('admin.types.default_hint')" />

        <div class="actions">
            <a class="btn btn-secondary" href="{{ route('admin.types.index') }}">{{ __('admin.cancel') }}</a>
            <button class="btn" type="submit">{{ __('admin.save') }}</button>
        </div>
    </form>
@endsection
