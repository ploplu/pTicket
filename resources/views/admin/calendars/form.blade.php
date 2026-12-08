@extends('admin.layout')

@section('title', __('admin.nav.calendars'))

@section('admin')
    <h1>{{ $calendar->exists ? $calendar->name : __('admin.calendars.new') }}</h1>

    @php($hours = old('hours', $calendar->hours ?? []))
    <form method="POST" class="admin-form" action="{{ $calendar->exists ? route('admin.calendars.update', $calendar) : route('admin.calendars.store') }}">
        @csrf
        @if ($calendar->exists) @method('PUT') @endif

        <section class="card">
            <div class="grid-2">
                <x-form.input name="name" :label="__('admin.name')" :value="$calendar->name" required maxlength="80" />
                <x-form.select name="timezone" :label="__('admin.calendars.timezone')" :value="$calendar->timezone ?? 'Europe/Luxembourg'"
                               :options="array_combine($timezones, $timezones)" />
            </div>
        </section>

        <section class="card">
            <h2>{{ __('admin.calendars.hours') }}</h2>
            <p class="muted small">{{ __('admin.calendars.hours_hint') }}</p>
            @error('hours')<div class="error">{{ $message }}</div>@enderror
            <div class="table-wrap">
                <table class="admin-table calendar-hours">
                    <tbody>
                        @foreach (range(1, 7) as $day)
                            <tr>
                                <th scope="row">{{ __('admin.calendars.days.'.$day) }}</th>
                                @foreach (range(0, \App\Http\Controllers\Admin\CalendarController::RANGES - 1) as $i)
                                    @php($range = array_values((array) ($hours[(string) $day][$i] ?? $hours[$day][$i] ?? ['', ''])))
                                    <td>
                                        <span class="time-range">
                                            <input type="time" name="hours[{{ $day }}][{{ $i }}][0]" value="{{ $range[0] ?? '' }}" aria-label="{{ __('admin.calendars.days.'.$day) }} {{ __('admin.calendars.from') }} {{ $i + 1 }}">
                                            –
                                            <input type="time" name="hours[{{ $day }}][{{ $i }}][1]" value="{{ $range[1] ?? '' }}" aria-label="{{ __('admin.calendars.days.'.$day) }} {{ __('admin.calendars.to') }} {{ $i + 1 }}">
                                        </span>
                                        @error("hours.{$day}.{$i}.0")<div class="error">{{ $message }}</div>@enderror
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        <section class="card">
            <h2>{{ __('admin.calendars.holidays') }}</h2>
            <x-form.textarea name="holidays" :label="__('admin.calendars.holidays_label')" :value="$calendar->holidays" rows="12" class="mono" :hint="__('admin.calendars.holidays_hint')" />
            @if ($upcoming)
                <p class="small"><strong>{{ __('admin.calendars.upcoming') }}</strong></p>
                <ul class="plain-list small">
                    @foreach ($upcoming as $date => $name)
                        <li><span class="mono">{{ \Carbon\CarbonImmutable::parse($date)->translatedFormat('D d.m.Y') }}</span> {{ $name }}</li>
                    @endforeach
                </ul>
            @endif
        </section>

        <div class="actions">
            <a class="btn btn-secondary" href="{{ route('admin.calendars.index') }}">{{ __('admin.cancel') }}</a>
            <button class="btn" type="submit">{{ __('admin.save') }}</button>
        </div>
    </form>
@endsection
