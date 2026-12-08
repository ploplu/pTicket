@extends('admin.layout')

@section('title', __('admin.nav.calendars'))

@section('admin')
    <div class="page-head">
        <h1>{{ __('admin.nav.calendars') }}</h1>
        <a class="btn" href="{{ route('admin.calendars.create') }}">{{ __('admin.add') }}</a>
    </div>
    <p class="muted">{{ __('admin.calendars.intro') }}</p>

    @forelse ($calendars as $calendar)
        <div class="card list-card">
            <div class="list-card-head">
                <strong>{{ $calendar->name }}</strong>
                <span class="row-actions">
                    <a href="{{ route('admin.calendars.edit', $calendar) }}">{{ __('admin.edit') }}</a>
                    <form method="POST" action="{{ route('admin.calendars.destroy', $calendar) }}" class="inline" data-confirm="{{ __('admin.calendars.confirm_delete') }}">
                        @csrf @method('DELETE')
                        <button class="btn-link danger" type="submit">{{ __('admin.delete') }}</button>
                    </form>
                </span>
            </div>
            <p class="small">
                @foreach (range(1, 7) as $day)
                    <span class="calendar-day"><strong>{{ __('admin.calendars.days_short.'.$day) }}</strong>
                        {{ collect($calendar->hours[(string) $day] ?? [])->map(fn ($r) => $r[0].'–'.$r[1])->join(', ') ?: '—' }}</span>
                @endforeach
            </p>
            <p class="muted small">{{ $calendar->timezone }} · {{ trans_choice('admin.calendars.holidays_count', count($calendar->holidaysIn((int) now()->format('Y'))), ['count' => count($calendar->holidaysIn((int) now()->format('Y')))]) }}
                · {{ __('admin.calendars.used_by') }}: {{ $calendar->slas->pluck('name')->join(', ') ?: __('admin.calendars.unused') }}</p>
        </div>
    @empty
        <p class="card muted">{{ __('admin.none_yet') }}</p>
    @endforelse
@endsection
