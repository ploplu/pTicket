@extends('admin.layout')

@section('title', __('admin.nav.roles'))

@section('admin')
    <div class="page-head">
        <h1>{{ __('admin.nav.roles') }}</h1>
        <a class="btn" href="{{ route('admin.roles.create') }}">+ {{ __('admin.roles.new') }}</a>
    </div>
    <p class="muted">{{ __('admin.roles.intro') }}</p>
    @error('role')<div class="alert alert-error">{{ $message }}</div>@enderror

    <div class="table-wrap">
        <table class="admin-table">
            <thead><tr>
                <th>{{ __('admin.name') }}</th><th>{{ __('admin.roles.kind') }}</th><th>{{ __('admin.roles.permissions_count') }}</th><th>{{ __('admin.roles.members') }}</th><th></th>
            </tr></thead>
            <tbody>
                @foreach ($roles as $role)
                    <tr>
                        <td>{{ $role->name }} @if ($role->isSystem())<span class="muted small">· {{ __('admin.roles.built_in') }}</span>@endif</td>
                        <td>{{ __('admin.roles.kinds.'.$role->kind) }}</td>
                        <td>
                            @if ($role->isAdmin())
                                {{ __('admin.roles.all_permissions') }}
                            @else
                                <span title="{{ implode(', ', $role->grants()) }}">{{ count($role->grants()) }}</span>
                            @endif
                        </td>
                        <td>{{ $role->users_count }}</td>
                        <td class="row-actions">
                            <a href="{{ route('admin.roles.edit', $role) }}">{{ __('admin.edit') }}</a>
                            @unless ($role->isSystem())
                                <form method="POST" action="{{ route('admin.roles.destroy', $role) }}" data-confirm="{{ __('admin.roles.confirm_delete', ['name' => $role->name]) }}">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="btn-link danger">{{ __('admin.delete') }}</button>
                                </form>
                            @endunless
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endsection
