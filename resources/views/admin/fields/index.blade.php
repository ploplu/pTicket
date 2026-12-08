@extends('admin.layout')

@section('title', __('admin.nav.fields'))

@section('admin')
    <div class="page-head">
        <h1>{{ __('admin.nav.fields') }}</h1>
        <a class="btn" href="{{ route('admin.fields.create') }}">{{ __('admin.add') }}</a>
    </div>
    <p class="muted">{{ __('admin.fields.intro') }}</p>

    @if ($fields->isEmpty())
        <p class="card muted">{{ __('admin.none_yet') }}</p>
    @else
        <div class="table-wrap">
            <table class="admin-table">
                <thead><tr>
                    <th>{{ __('admin.fields.label') }}</th><th>{{ __('admin.fields.key') }}</th><th>{{ __('admin.fields.type') }}</th>
                    <th>{{ __('admin.fields.scope') }}</th><th class="num">{{ __('admin.fields.values') }}</th><th></th>
                </tr></thead>
                <tbody>
                    @foreach ($fields as $field)
                        <tr @class(['inactive' => ! $field->active])>
                            <td>{{ $field->label }} @if ($field->required)<span class="muted small">*</span>@endif @unless ($field->active)<span class="muted small">({{ __('admin.inactive') }})</span>@endunless</td>
                            <td><code>{{ $field->key }}</code></td>
                            <td>{{ __('admin.fields.types.'.$field->type) }}</td>
                            <td>{{ $field->queue?->name ?? __('admin.fields.global') }}</td>
                            <td class="num">{{ $field->values_count }}</td>
                            <td class="row-actions">
                                <a href="{{ route('admin.fields.edit', $field) }}">{{ __('admin.edit') }}</a>
                                <form method="POST" action="{{ route('admin.fields.destroy', $field) }}" class="inline" data-confirm="{{ __('admin.fields.confirm_delete', ['count' => $field->values_count]) }}">
                                    @csrf @method('DELETE')
                                    <button class="btn-link danger" type="submit">{{ __('admin.delete') }}</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
@endsection
