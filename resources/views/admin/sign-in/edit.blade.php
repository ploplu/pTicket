@extends('admin.layout')

@section('title', __('admin.nav.sign_in').': '.__('admin.sign_in.tabs.password'))

@section('admin')
    @include('admin.sign-in._tabs')
    <p class="muted">{{ __('admin.sign_in.intro') }}</p>

    <form method="POST" class="admin-form" action="{{ route('admin.sign-in.update') }}">
        @csrf
        @method('PUT')

        <section class="card">
            <x-form.checkbox name="staff" :label="__('admin.sign_in.staff')" :checked="$config['staff']" :hint="__('admin.sign_in.staff_hint')" />
            @error('staff')<div class="error">{{ $message }}</div>@enderror
            @if ($failOpen)
                <p class="error">{{ __('admin.sign_in.fail_open') }}</p>
            @endif
            <ul class="small muted">
                <li><a href="{{ route('admin.microsoft.edit') }}">{{ __('admin.sign_in.tabs.microsoft') }}</a>: {{ $microsoft ? __('admin.sign_in.on') : __('admin.sign_in.off') }}</li>
                <li><a href="{{ route('admin.directory.edit') }}">{{ __('admin.sign_in.tabs.directory') }}</a>: {{ $directory ? __('admin.sign_in.on') : __('admin.sign_in.off') }}</li>
            </ul>
        </section>

        <section class="card">
            <x-form.checkbox name="customers" :label="__('admin.sign_in.customers')" :checked="$config['customers']" :hint="__('admin.sign_in.customers_hint')" />
        </section>

        <div class="actions">
            <button class="btn" type="submit">{{ __('admin.save') }}</button>
        </div>
    </form>
@endsection
