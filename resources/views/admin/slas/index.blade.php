@extends('admin.layout')

@section('title', __('admin.nav.slas'))

@section('admin')
    <div class="page-head">
        <h1>{{ __('admin.nav.slas') }}</h1>
        <a class="btn" href="{{ route('admin.slas.create') }}">{{ __('admin.add') }}</a>
    </div>
    <p class="muted">{{ __('admin.slas.intro') }}</p>

    @if ($slas->isEmpty())
        <p class="card muted">{{ __('admin.none_yet') }}</p>
    @else
        <div class="table-wrap">
            <table class="admin-table">
                <thead><tr>
                    <th>{{ __('admin.name') }}</th>
                    @foreach (\App\Models\Sla::METRICS as $metric)<th class="num">{{ __('tickets.sla.metrics.'.$metric) }}</th>@endforeach
                    <th>{{ __('admin.slas.used_by') }}</th><th></th>
                </tr></thead>
                <tbody>
                    @foreach ($slas as $sla)
                        <tr @class(['muted' => ! $sla->active])>
                            <td>
                                <strong>{{ $sla->name }}</strong>@unless ($sla->active) <span class="role-badge">{{ __('admin.inactive') }}</span>@endunless
                                <div class="small muted">🕘 {{ $sla->calendar?->name ?? __('admin.slas.calendar_none') }}</div>
                                @if ($sla->comment)<div class="small muted">{{ \Illuminate\Support\Str::limit($sla->comment, 120) }}</div>@endif
                            </td>
                            @foreach (\App\Models\Sla::METRICS as $metric)
                                <td class="num">{{ $sla->hours($metric) ? __('tickets.sla.hours', ['n' => $sla->hours($metric)]) : '—' }}</td>
                            @endforeach
                            <td class="small">
                                {{ $sla->queues->pluck('name')->join(', ') ?: __('admin.slas.no_queue') }}
                                <div class="muted">{{ trans_choice('admin.slas.tickets', $sla->tickets_count, ['count' => $sla->tickets_count]) }}</div>
                            </td>
                            <td class="row-actions">
                                <a href="{{ route('admin.slas.edit', $sla) }}">{{ __('admin.edit') }}</a>
                                <form method="POST" action="{{ route('admin.slas.destroy', $sla) }}" class="inline" data-confirm="{{ __('admin.slas.confirm_delete') }}">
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
