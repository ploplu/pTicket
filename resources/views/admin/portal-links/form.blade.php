@extends('admin.layout')

@section('title', __('admin.nav.portal_links'))

@section('admin')
    <h1>{{ $link->exists ? $link->label : __('admin.portal_links.new') }}</h1>

    <form method="POST" class="card admin-form-narrow" action="{{ $link->exists ? route('admin.portal-links.update', $link) : route('admin.portal-links.store') }}">
        @csrf
        @if ($link->exists) @method('PUT') @endif

        <x-form.input name="label" :label="__('admin.portal_links.label')" :value="$link->label" required maxlength="80" :hint="__('admin.portal_links.label_hint')" />
        <x-form.input name="url" :label="__('admin.portal_links.url')" :value="$link->url" required maxlength="500" placeholder="https://www.example.lu/privacy" :hint="__('admin.portal_links.url_hint')" />
        <div class="grid-2">
            <x-form.select name="placement" :label="__('admin.portal_links.placement')" :value="$link->placement" :options="__('admin.portal_links.placements')" />
            <x-form.input name="position" type="number" min="0" :label="__('admin.position')" :value="$link->position" required />
        </div>
        <x-form.checkbox name="new_tab" :label="__('admin.portal_links.new_tab')" :checked="$link->new_tab" />
        <x-form.checkbox name="active" :label="__('admin.active')" :checked="$link->exists ? $link->active : true" />

        <div class="actions">
            <a class="btn btn-secondary" href="{{ route('admin.portal-links.index') }}">{{ __('admin.cancel') }}</a>
            <button class="btn" type="submit">{{ __('admin.save') }}</button>
        </div>
    </form>
@endsection
