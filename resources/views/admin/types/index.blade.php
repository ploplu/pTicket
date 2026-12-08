@extends('admin.layout')

@section('title', __('admin.nav.types'))

@section('admin')
    <div class="page-head">
        <h1>{{ __('admin.nav.types') }}</h1>
        <a class="btn" href="{{ route('admin.types.create') }}">{{ __('admin.add') }}</a>
    </div>
    <p class="muted">{{ __('admin.types.intro') }}</p>
    @error('type')<div class="alert alert-error">{{ $message }}</div>@enderror

    <div class="table-wrap">
        <table class="admin-table">
            <thead><tr><th>{{ __('admin.name') }}</th><th>{{ __('admin.types.slug') }}</th><th class="num">{{ __('admin.types.tickets') }}</th><th></th></tr></thead>
            <tbody>
                @foreach ($types as $type)
                    <tr @class(['muted' => ! $type->active])>
                        <td>
                            <strong>{{ $type->label() }}</strong>
                            @if ($type->is_default) <span class="role-badge">{{ __('admin.types.default') }}</span>@endif
                            @unless ($type->active) <span class="role-badge">{{ __('admin.inactive') }}</span>@endunless
                        </td>
                        <td><code>{{ $type->slug }}</code></td>
                        <td class="num">{{ $type->tickets_count }}</td>
                        <td class="row-actions">
                            <a href="{{ route('admin.types.edit', $type) }}">{{ __('admin.edit') }}</a>
                            @unless ($type->is_default)
                                <form method="POST" action="{{ route('admin.types.destroy', $type) }}" class="inline" data-confirm="{{ __('admin.types.confirm_delete', ['name' => $type->name]) }}">
                                    @csrf @method('DELETE')
                                    <button class="btn-link danger" type="submit">{{ __('admin.delete') }}</button>
                                </form>
                            @endunless
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endsection
