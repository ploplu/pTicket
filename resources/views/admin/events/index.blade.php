@extends('admin.layout')

@section('title', __('admin.nav.event_rules'))

@section('admin')
    <div class="page-head">
        <h1>{{ __('admin.nav.event_rules') }}</h1>
        <a class="btn" href="{{ route('admin.event-rules.create') }}">{{ __('admin.add') }}</a>
    </div>
    <p class="muted">{{ __('admin.events.intro') }}</p>

    <div class="table-wrap">
        <table class="admin-table">
            <thead><tr>
                <th>{{ __('admin.name') }}</th><th>{{ __('admin.events.trigger') }}</th>
                <th>{{ __('admin.events.conditions') }}</th><th>{{ __('admin.events.actions') }}</th><th></th>
            </tr></thead>
            <tbody>
                @forelse ($rules as $rule)
                    <tr @class(['inactive' => ! $rule->active])>
                        <td>{{ $rule->name }}@unless ($rule->active) <span class="muted small">({{ __('admin.inactive') }})</span>@endunless</td>
                        <td>{{ __('admin.events.triggers.'.$rule->trigger) }}</td>
                        <td class="small">
                            @forelse ((array) $rule->conditions as $condition)
                                <div>{{ __('admin.events.fields.'.$condition['field']) }} {{ __('admin.events.operators.'.$condition['operator']) }} <code>{{ $condition['value'] }}</code></div>
                            @empty
                                <span class="muted">{{ __('admin.events.always') }}</span>
                            @endforelse
                        </td>
                        <td class="small">{{ $rule->actions->map(fn ($a) => __('admin.events.types.'.$a->type))->join(', ') ?: '–' }}</td>
                        <td class="row-actions">
                            <a href="{{ route('admin.event-rules.edit', $rule) }}">{{ __('admin.edit') }}</a>
                            <form method="POST" action="{{ route('admin.event-rules.destroy', $rule) }}" class="inline" data-confirm="{{ __('admin.confirm_delete') }}">
                                @csrf @method('DELETE')
                                <button class="btn-link danger" type="submit">{{ __('admin.delete') }}</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="muted">{{ __('admin.none_yet') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
