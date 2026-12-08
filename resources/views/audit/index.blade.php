@extends('admin.layout')

@section('title', __('audit.title'))

@section('admin')
    <h1>📜 {{ __('audit.title') }}</h1>
    <p class="muted">{{ __('audit.intro') }}</p>

    <form class="toolbar" method="GET" action="{{ route('admin.audit.index') }}">
        <label class="sr-only" for="audit-q">{{ __('audit.search') }}</label>
        <input type="search" id="audit-q" name="q" value="{{ $filters['q'] }}" placeholder="{{ __('audit.search') }}" class="toolbar-search">
        <label class="sr-only" for="audit-area">{{ __('audit.area') }}</label>
        <select id="audit-area" name="area" data-autosubmit>
            <option value="">{{ __('audit.all_areas') }}</option>
            @foreach ($areas as $area)
                <option value="{{ $area }}" @selected($filters['area'] === $area)>{{ \Illuminate\Support\Facades\Lang::has('audit.areas.'.$area) ? __('audit.areas.'.$area) : $area }}</option>
            @endforeach
        </select>
        <label class="audit-date small muted">{{ __('audit.from') }} <input type="date" name="from" value="{{ $filters['from'] }}"></label>
        <label class="audit-date small muted">{{ __('audit.to') }} <input type="date" name="to" value="{{ $filters['to'] }}"></label>
        <button class="btn btn-secondary" type="submit">{{ __('tickets.apply') }}</button>
    </form>

    @if ($entries->isEmpty())
        <div class="card muted">{{ __('audit.none') }}</div>
    @else
        <div class="table-wrap">
            <table class="admin-table audit-table">
                <thead><tr>
                    <th>{{ __('audit.when') }}</th><th>{{ __('audit.who') }}</th><th>{{ __('audit.what') }}</th><th>{{ __('audit.subject') }}</th><th>{{ __('audit.details') }}</th>
                </tr></thead>
                <tbody>
                    @foreach ($entries as $entry)
                        <tr>
                            <td class="nowrap small">{{ \App\Support\LocalTime::format($entry->created_at, 'Y-m-d H:i:s') }}</td>
                            <td class="small">
                                {{ $entry->user_name ?? __('audit.nobody') }}
                                @if ($entry->ip)<div class="muted">{{ $entry->ip }}</div>@endif
                            </td>
                            <td><code class="audit-action audit-{{ $entry->area() }}">{{ $entry->action }}</code></td>
                            <td class="small">
                                @if ($entry->subject_type)<span class="muted">{{ $entry->subject_type }}</span>@endif
                                {{ $entry->subject_label }}
                                @if ($entry->subject_id && ! $entry->subject_label)#{{ $entry->subject_id }}@endif
                            </td>
                            <td class="small audit-context">
                                @foreach ($entry->details() as $key => $value)
                                    <div><span class="muted">{{ $key }}:</span> {{ $value }}</div>
                                @endforeach
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $entries->links() }}
    @endif
@endsection
