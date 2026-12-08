@extends('admin.layout')

@section('title', __('admin.nav.statuses'))

@section('admin')
    <div class="page-head">
        <h1>{{ __('admin.nav.statuses') }}</h1>
        <a class="btn" href="{{ route('admin.statuses.create') }}">{{ __('admin.add') }}</a>
    </div>
    <p class="muted">{{ __('admin.statuses.intro') }}</p>
    @error('status')<div class="alert alert-error">{{ $message }}</div>@enderror

    <div class="table-wrap">
        <table class="admin-table">
            <thead><tr>
                <th>{{ __('admin.name') }}</th><th>{{ __('admin.statuses.state') }}</th><th>{{ __('admin.statuses.slug') }}</th>
                <th class="num">{{ __('admin.statuses.tickets') }}</th><th class="num">{{ __('admin.position') }}</th><th></th>
            </tr></thead>
            <tbody>
                @foreach ($statuses as $status)
                    <tr @class(['muted' => ! $status->active])>
                        <td>
                            @include('tickets._badge', ['status' => $status]) @if ($status->is_system)<span class="muted small">{{ __('admin.system') }}</span>@endif
                            @unless ($status->active)<span class="role-badge">{{ __('admin.inactive') }}</span>@endunless
                            @if ($status->comment)<div class="small muted">{{ $status->comment }}</div>@endif
                        </td>
                        <td>{{ __('admin.states.'.$status->state->value) }}</td>
                        <td><code>{{ $status->slug }}</code></td>
                        <td class="num">{{ $status->tickets_count }}</td>
                        <td class="num">{{ $status->position }}</td>
                        <td class="row-actions">
                            <a href="{{ route('admin.statuses.edit', $status) }}">{{ __('admin.edit') }}</a>
                            @unless ($status->is_system)
                                <form method="POST" action="{{ route('admin.statuses.destroy', $status) }}" class="inline" data-confirm="{{ __('admin.statuses.confirm_delete') }}">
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
