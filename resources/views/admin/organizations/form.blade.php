@extends('admin.layout')

@section('title', __('admin.nav.organizations'))

@section('admin')
    <h1>{{ $organization->exists ? $organization->name : __('admin.organizations.new') }}</h1>

    <form method="POST" class="card admin-form-narrow" action="{{ $organization->exists ? route('admin.organizations.update', $organization) : route('admin.organizations.store') }}">
        @csrf
        @if ($organization->exists) @method('PUT') @endif

        <x-form.input name="name" :label="__('admin.name')" :value="$organization->name" required maxlength="120" />
        <x-form.textarea name="domains" :label="__('admin.organizations.domains')" :value="$organization->domains" rows="3" :hint="__('admin.organizations.domains_hint')" />
        <x-form.checkbox name="shared" :label="__('admin.organizations.shared')" :checked="$organization->shared" :hint="__('admin.organizations.shared_hint')" />
        <x-form.textarea name="note" :label="__('admin.organizations.note')" :value="$organization->note" rows="3" :hint="__('admin.organizations.note_hint')" />

        <div class="actions">
            <a class="btn btn-secondary" href="{{ route('admin.organizations.index') }}">{{ __('admin.cancel') }}</a>
            <button class="btn" type="submit">{{ __('admin.save') }}</button>
        </div>
    </form>

    @if ($organization->exists)
        <section class="card admin-form-narrow">
            <h2>{{ __('admin.organizations.members') }} ({{ $members->count() }})</h2>
            <p class="muted small">{{ trans_choice('admin.organizations.tickets', $tickets, ['count' => $tickets]) }} ·
                <a href="{{ route('tickets.index', ['q' => $organization->name, 'state' => 'all']) }}">{{ __('admin.organizations.show_tickets') }}</a></p>
            @forelse ($members as $member)
                <div class="small"><a href="{{ route('admin.customers.edit', $member) }}">{{ $member->name }}</a> <span class="muted">&lt;{{ $member->email }}&gt;</span></div>
            @empty
                <p class="muted small">{{ __('admin.organizations.no_members') }}</p>
            @endforelse
        </section>

        <form method="POST" action="{{ route('admin.organizations.destroy', $organization) }}" class="danger-zone" data-confirm="{{ __('admin.organizations.confirm_delete') }}">
            @csrf @method('DELETE')
            <button class="btn btn-danger" type="submit">{{ __('admin.delete') }}</button>
        </form>
    @endif
@endsection
