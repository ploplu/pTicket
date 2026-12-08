@extends('layouts.base')

@section('title', __('account.profile'))

@section('content')
    @include('account._tabs')
    <h1>{{ __('account.profile') }}</h1>
    <p class="muted">{{ __('account.profile_intro') }}</p>

    <form method="POST" action="{{ route('account.profile.update') }}" class="card">
        @csrf @method('PUT')
        <x-form.input name="name" :label="__('admin.staff.display_name')" :value="$user->name" required maxlength="100" autocomplete="name" :hint="__('account.display_name_hint')" />
        <div class="grid-2">
            <x-form.input name="team" :label="__('admin.staff.team')" :value="$user->team" maxlength="100" :hint="__('admin.staff.team_hint')" />
            <x-form.input name="phone" type="tel" :label="__('admin.staff.phone')" :value="$user->phone" maxlength="40" autocomplete="tel" :hint="__('admin.staff.phone_hint')" />
        </div>
        <div class="actions"><button class="btn" type="submit">{{ __('account.save') }}</button></div>
    </form>
@endsection
