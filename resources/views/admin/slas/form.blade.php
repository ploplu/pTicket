@extends('admin.layout')

@section('title', __('admin.nav.slas'))

@section('admin')
    <h1>{{ $sla->exists ? $sla->name : __('admin.slas.new') }}</h1>

    <form method="POST" class="card admin-form-narrow" action="{{ $sla->exists ? route('admin.slas.update', $sla) : route('admin.slas.store') }}">
        @csrf
        @if ($sla->exists) @method('PUT') @endif

        <x-form.input name="name" :label="__('admin.name')" :value="$sla->name" required maxlength="80" />
        <p class="muted small">{{ __('admin.slas.hours_hint') }}</p>
        <div class="grid-3">
            @foreach (\App\Models\Sla::METRICS as $metric)
                <x-form.input :name="$metric.'_hours'" type="number" min="1" max="8760" step="1" :label="__('admin.slas.hours_label', ['metric' => __('tickets.sla.metrics.'.$metric)])"
                              :value="$sla->hours($metric)" :hint="__('admin.slas.hints.'.$metric)" />
            @endforeach
        </div>
        <x-form.select name="calendar_id" :label="__('admin.slas.calendar')" :value="$sla->calendar_id" :placeholder="__('admin.slas.calendar_none')"
                       :options="$calendars->all()" :hint="__('admin.slas.calendar_hint')" />
        <x-form.textarea name="comment" :label="__('admin.slas.comment')" :value="$sla->comment" rows="3" maxlength="2000" :hint="__('admin.slas.comment_hint')" />
        <x-form.checkbox name="active" :label="__('admin.active')" :checked="$sla->exists ? $sla->active : true" :hint="__('admin.slas.active_hint')" />

        <div class="actions">
            <a class="btn btn-secondary" href="{{ route('admin.slas.index') }}">{{ __('admin.cancel') }}</a>
            <button class="btn" type="submit">{{ __('admin.save') }}</button>
        </div>
    </form>
@endsection
