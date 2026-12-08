@extends('admin.layout')

@section('title', __('admin.nav.statuses'))

@section('admin')
    <h1>{{ $status->exists ? $status->name : __('admin.statuses.new') }}</h1>

    <form method="POST" class="card admin-form-narrow"
          action="{{ $status->exists ? route('admin.statuses.update', $status) : route('admin.statuses.store') }}">
        @csrf
        @if ($status->exists) @method('PUT') @endif

        <x-form.input name="name" :label="__('admin.name')" :value="$status->name" required maxlength="40" />
        <x-form.select name="state" :label="__('admin.statuses.state')" :value="$status->state"
                       :options="collect(\App\Enums\TicketState::cases())->mapWithKeys(fn ($s) => [$s->value => __('admin.states.'.$s->value)])->all()"
                       :disabled="$status->is_system" :hint="$status->is_system ? __('admin.statuses.system_state') : __('admin.statuses.state_hint')" />
        <div class="grid-2">
            <x-form.input name="color" type="color" :label="__('admin.statuses.color')" :value="$status->color" />
            <x-form.input name="position" type="number" min="0" :label="__('admin.position')" :value="$status->position" />
        </div>
        <div data-show-when="state=paused" @if ($status->is_system && $status->state !== \App\Enums\TicketState::Paused) hidden @endif>
            <x-form.select name="pending_action" :label="__('admin.statuses.pending_action')" :value="$status->pending_action" :placeholder="__('admin.statuses.pending_none')"
                           :options="collect(\App\Models\TicketStatus::PENDING_ACTIONS)->mapWithKeys(fn ($a) => [$a => __('tickets.pending.actions.'.$a)])->all()"
                           :hint="__('admin.statuses.pending_hint')" />
        </div>
        <x-form.textarea name="comment" :label="__('admin.statuses.comment')" :value="$status->comment" rows="3" maxlength="1000" :hint="__('admin.statuses.comment_hint')" />
        @if ($status->is_system)
            <p class="muted small">{{ __('admin.statuses.system_active') }}</p>
        @else
            <x-form.checkbox name="active" :label="__('admin.active')" :checked="$status->exists ? $status->active : true" :hint="__('admin.statuses.active_hint')" />
        @endif

        <div class="actions">
            <a class="btn btn-secondary" href="{{ route('admin.statuses.index') }}">{{ __('admin.cancel') }}</a>
            <button class="btn" type="submit">{{ __('admin.save') }}</button>
        </div>
    </form>
@endsection
