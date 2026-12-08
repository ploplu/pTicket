@extends('admin.layout')

@section('title', __('admin.nav.customers'))

@section('admin')
    <h1>{{ $user->name }}</h1>
    <p class="muted">{{ $user->email }} · {{ trans_choice('admin.customers.ticket_count', $user->customer_tickets_count, ['count' => $user->customer_tickets_count]) }}</p>

    <form method="POST" class="card admin-form-narrow" action="{{ route('admin.customers.update', $user) }}">
        @csrf @method('PUT')

        <x-form.input name="name" :label="__('admin.name')" :value="$user->name" required maxlength="100" />
        <x-form.input name="email" type="email" :label="__('admin.email')" :value="$user->email" required maxlength="255" :hint="__('admin.customers.email_hint')" />

        @if ($mergeWith)
            <div class="alert alert-warning">
                <strong>{{ __('admin.customers.merge_title') }}</strong>
                <p>{{ __('admin.customers.merge_text', [
                    'email' => $mergeWith->email,
                    'name' => $mergeWith->name,
                    'tickets' => trans_choice('admin.customers.ticket_count', $mergeWith->customer_tickets_count, ['count' => $mergeWith->customer_tickets_count]),
                    'own' => trans_choice('admin.customers.ticket_count', $user->customer_tickets_count, ['count' => $user->customer_tickets_count]),
                ]) }}</p>
                <button class="btn" type="submit" name="merge" value="1">{{ __('admin.customers.merge', ['name' => $mergeWith->name]) }}</button>
            </div>
        @endif
        <x-form.select name="classification" :label="__('admin.customers.classification')" :value="$user->classification"
                       :options="collect(\App\Enums\UserClassification::cases())->mapWithKeys(fn ($c) => [$c->value => __('admin.classifications.'.$c->value)])->all()"
                       :hint="__('admin.customers.classification_hint')" />
        <x-form.select name="organization_id" :label="__('admin.organizations.organization')" :value="$user->organization_id"
                       :placeholder="__('admin.organizations.none')" :options="$organizations->all()" :hint="__('admin.organizations.member_hint')" />
        <x-form.checkbox name="is_active" :label="__('admin.active')" :checked="$user->is_active" :hint="__('admin.customers.active_hint')" />
        <x-form.checkbox name="mfa_enabled" :label="__('admin.staff.mfa_enabled')" :checked="$user->mfa_enabled" :hint="__('admin.customers.mfa_hint')" />

        <div class="actions">
            <a class="btn btn-secondary" href="{{ route('admin.customers.index') }}">{{ __('admin.cancel') }}</a>
            <button class="btn" type="submit">{{ __('admin.save') }}</button>
        </div>
    </form>

    <form method="POST" action="{{ route('admin.customers.destroy', $user) }}" class="danger-zone admin-form-narrow"
          data-confirm="{{ trans_choice('admin.customers.delete_confirm', $user->customer_tickets_count, ['count' => $user->customer_tickets_count, 'name' => $user->name, 'email' => $user->email]) }}">
        @csrf @method('DELETE')
        <button class="btn-link danger" type="submit">{{ __('admin.customers.delete') }}</button>
    </form>
@endsection
