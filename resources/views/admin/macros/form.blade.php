@extends('admin.layout')

@section('title', __('admin.nav.macros'))

@section('admin')
    <h1>{{ $macro->exists ? $macro->name : __('admin.macros.new') }}</h1>
    @php($c = (array) $macro->changes)

    <form method="POST" class="admin-form" action="{{ $macro->exists ? route('admin.macros.update', $macro) : route('admin.macros.store') }}">
        @csrf
        @if ($macro->exists) @method('PUT') @endif

        <section class="card">
            <div class="grid-3">
                <x-form.input name="name" :label="__('admin.name')" :value="$macro->name" required maxlength="80" />
                <x-form.input name="icon" :label="__('admin.icon')" :value="$macro->icon" maxlength="8" :hint="__('admin.icon_hint')" />
                <x-form.input name="position" type="number" min="0" :label="__('admin.position')" :value="$macro->position" required />
            </div>
            <x-form.checkbox name="active" :label="__('admin.active')" :checked="$macro->exists ? $macro->active : true" />
        </section>

        <section class="card">
            <h2>{{ __('admin.macros.changes') }}</h2>
            <p class="muted small">{{ __('admin.macros.changes_hint') }}</p>
            <div class="grid-2">
                <x-form.select name="status_id" :label="__('tickets.status')" :value="$c['status_id'] ?? null" :placeholder="__('tickets.bulk_unchanged')" :options="$statuses->all()" />
                <x-form.select name="owner" :label="__('tickets.owner')" :value="$c['owner'] ?? null" :placeholder="__('tickets.bulk_unchanged')"
                               :options="['me' => __('admin.macros.owner_me'), 'none' => __('tickets.bulk_unassign')] + $staff->all()" />
                <x-form.select name="queue_id" :label="__('tickets.queue')" :value="$c['queue_id'] ?? null" :placeholder="__('tickets.bulk_unchanged')"
                               :options="$queues->mapWithKeys(fn ($q) => [$q->id => str_repeat('· ', $q->depth).$q->name])->all()" />
                <x-form.select name="priority" :label="__('tickets.priority')" :value="$c['priority'] ?? null" :placeholder="__('tickets.bulk_unchanged')" :options="__('tickets.priorities')" />
                <x-form.select name="type_id" :label="__('tickets.type_label')" :value="$c['type_id'] ?? null" :placeholder="__('tickets.bulk_unchanged')"
                               :options="$types->mapWithKeys(fn ($t) => [$t->id => $t->label()])->all()" />
                <x-form.input name="add_tags" :label="__('admin.macros.add_tags')" :value="implode(', ', (array) ($c['add_tags'] ?? []))" maxlength="2000" />
            </div>
            <x-form.textarea name="note" :label="__('admin.macros.note')" :value="$c['note'] ?? null" rows="4" :hint="__('admin.macros.note_hint')" />
        </section>

        <div class="actions">
            <a class="btn btn-secondary" href="{{ route('admin.macros.index') }}">{{ __('admin.cancel') }}</a>
            <button class="btn" type="submit">{{ __('admin.save') }}</button>
        </div>
    </form>
@endsection
