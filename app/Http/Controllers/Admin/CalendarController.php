<?php

namespace App\Http\Controllers\Admin;

use App\Models\Calendar;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Business hours and holidays for SLAs. Deleting a calendar makes its SLAs
 * count around the clock again.
 */
class CalendarController extends AdminController
{
    /** Time ranges per weekday in the form. */
    public const RANGES = 2;

    public function index(): View
    {
        return view('admin.calendars.index', ['calendars' => Calendar::with('slas:id,name,calendar_id')->orderBy('name')->get()]);
    }

    public function create(): View
    {
        $weekday = [['08:00', '12:00'], ['13:00', '17:00']];

        return $this->form(new Calendar(['hours' => ['1' => $weekday, '2' => $weekday, '3' => $weekday, '4' => $weekday, '5' => $weekday]]));
    }

    public function store(Request $request): RedirectResponse
    {
        $calendar = Calendar::create($this->validated($request, null));
        $this->audit('calendar.created', $calendar, ['name' => $calendar->name]);

        return $this->done('admin.calendars.edit', __('admin.saved'), $calendar);
    }

    public function edit(Calendar $calendar): View
    {
        return $this->form($calendar);
    }

    public function update(Request $request, Calendar $calendar): RedirectResponse
    {
        $calendar->update($this->validated($request, $calendar));
        $this->audit('calendar.updated', $calendar, ['name' => $calendar->name]);

        return $this->done('admin.calendars.edit', __('admin.saved'), $calendar);
    }

    public function destroy(Calendar $calendar): RedirectResponse
    {
        $calendar->delete();
        $this->audit('calendar.deleted', $calendar, ['name' => $calendar->name]);

        return $this->done('admin.calendars.index', __('admin.deleted'));
    }

    private function form(Calendar $calendar): View
    {
        // The holidays of this year and next, as a check of what was typed.
        $year = (int) now()->format('Y');
        $upcoming = $calendar->exists
            ? array_filter($calendar->holidaysIn($year) + $calendar->holidaysIn($year + 1), fn ($date) => $date >= now()->format('Y-m-d'), ARRAY_FILTER_USE_KEY)
            : [];

        return view('admin.calendars.form', [
            'calendar' => $calendar,
            'upcoming' => array_slice($upcoming, 0, 12, true),
            'timezones' => timezone_identifiers_list(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Calendar $calendar): array
    {
        $time = ['nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d$|^24:00$/'];
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('calendars', 'name')->ignore($calendar)],
            'timezone' => ['required', 'timezone:all'],
            'hours' => ['array'],
            'hours.*' => ['array'],
            'hours.*.*' => ['array'],
            'hours.*.*.0' => $time,
            'hours.*.*.1' => $time,
            'holidays' => ['nullable', 'string', 'max:5000'],
        ], ['name.unique' => __('admin.calendars.name_taken')]);

        $hours = [];
        $errors = [];
        foreach (range(1, 7) as $day) {
            $hours[(string) $day] = [];
            foreach (range(0, self::RANGES - 1) as $i) {
                [$from, $to] = array_pad((array) ($data['hours'][$day][$i] ?? []), 2, null);
                if (blank($from) && blank($to)) {
                    continue;
                }
                if (blank($from) || blank($to) || $to <= $from) {
                    $errors["hours.{$day}.{$i}.0"] = __('admin.calendars.bad_range');

                    continue;
                }
                $hours[(string) $day][] = [$from, $to];
            }
        }

        try {
            Calendar::parseHolidays((string) ($data['holidays'] ?? ''));
        } catch (\InvalidArgumentException $e) {
            $errors['holidays'] = __('admin.calendars.bad_holiday', ['line' => $e->getMessage()]);
        }

        if (! array_filter($hours)) {
            $errors['hours'] = __('admin.calendars.no_hours');
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return [
            'name' => trim($data['name']),
            'timezone' => $data['timezone'],
            'hours' => $hours,
            'holidays' => filled($data['holidays'] ?? null) ? trim(str_replace("\r\n", "\n", $data['holidays'])) : null,
        ];
    }
}
