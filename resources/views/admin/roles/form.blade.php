@extends('admin.layout')

@section('title', $role->exists ? $role->name : __('admin.roles.new'))

@section('admin')
    <h1>{{ $role->exists ? $role->name : __('admin.roles.new') }}</h1>

    <form method="POST" action="{{ $role->exists ? route('admin.roles.update', $role) : route('admin.roles.store') }}">
        @csrf
        @if ($role->exists) @method('PUT') @endif

        <section class="card">
            <x-form.input name="name" :label="__('admin.name')" :value="$role->name" required maxlength="100" />
            <p class="muted small">{{ __('admin.roles.kind') }}: {{ __('admin.roles.kinds.'.$role->kind) }}</p>
        </section>

        <section class="card">
            <h2>{{ __('admin.roles.permissions') }}</h2>
            @if ($role->isAdmin())
                <p class="alert alert-warning">{{ __('admin.roles.admin_fixed') }}</p>
            @endif
            @error('permissions')<div class="error">{{ $message }}</div>@enderror
            @error('permissions.*')<div class="error">{{ $message }}</div>@enderror

            @php($checked = old('permissions', $granted))
            @foreach ($groups as $group => $permissions)
                <fieldset class="permission-group">
                    <legend>{{ __('admin.roles.groups.'.$group) }}</legend>
                    <div class="permission-grid">
                        @foreach ($permissions as $permission)
                            <label class="check permission">
                                <input type="checkbox" name="permissions[]" value="{{ $permission }}" @checked(in_array($permission, $checked, true)) @disabled($role->isAdmin() && ! in_array($permission, \App\Auth\Permissions::OPT_IN, true))>
                                <span>
                                    {{ __('admin.roles.permission_labels.'.$permission) }}
                                    <code class="small">{{ $permission }}</code>
                                </span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>
            @endforeach
        </section>

        <div class="actions">
            <a class="btn btn-secondary" href="{{ route('admin.roles.index') }}">{{ __('admin.cancel') }}</a>
            <button class="btn" type="submit">{{ __('admin.save') }}</button>
        </div>
    </form>
@endsection
