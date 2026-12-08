<?php

namespace Tests\Feature\Tickets;

use App\Models\Calendar;
use App\Models\Sla;
use App\Models\User;
use App\Tickets\SlaClock;
use Carbon\CarbonImmutable;

class CalendarTest extends TicketTestCase
{
    private Calendar $lux;

    protected function setUp(): void
    {
        parent::setUp();
        $this->lux = Calendar::where('name', 'Luxembourg office hours')->sole();
    }

    private function at(string $time): CarbonImmutable
    {
        return CarbonImmutable::parse($time, 'Europe/Luxembourg');
    }

    public function test_easter_and_the_luxembourg_holidays(): void
    {
        $this->assertSame([
            '2026-01-01', '2026-04-06', '2026-05-01', '2026-05-09', '2026-05-14', '2026-05-25',
            '2026-06-23', '2026-08-15', '2026-11-01', '2026-12-25', '2026-12-26',
        ], array_keys($this->lux->holidaysIn(2026)));
        $this->assertSame('Easter Monday', $this->lux->holidaysIn(2027)['2027-03-29']); // Easter 2027: 28 March
        $this->assertSame('Whit Monday', $this->lux->holidaysIn(2025)['2025-06-09']);
    }

    public function test_business_minutes_skip_nights_weekends_lunch_and_holidays(): void
    {
        // Friday 16:00 → Monday 09:00: one hour on Friday, one on Monday.
        $this->assertSame(120, $this->lux->minutesBetween($this->at('2026-10-23 16:00'), $this->at('2026-10-26 09:00')));
        // Lunch break 12:00–13:00 does not count.
        $this->assertSame(60, $this->lux->minutesBetween($this->at('2026-10-26 11:30'), $this->at('2026-10-26 13:30')));
        // 4 business hours from Thursday 31 Dec 2026 15:00: 2 h Thursday; Friday 1 Jan is New Year's Day,
        // then the weekend, so Monday 4 Jan 08:00 + 2 h = 10:00.
        $this->assertEquals($this->at('2027-01-04 10:00'), $this->lux->addMinutes($this->at('2026-12-31 15:00'), 240));
        // Times are compared as moments, whatever the timezone they are given in.
        $this->assertSame(60, $this->lux->minutesBetween($this->at('2026-10-26 08:00')->utc(), $this->at('2026-10-26 09:00')));
    }

    public function test_sla_clocks_count_business_hours_only(): void
    {
        $sla = Sla::create(['name' => 'Office', 'first_response_hours' => 4, 'calendar_id' => $this->lux->id]);
        $this->general->update(['sla_id' => $sla->id]);

        $this->travelTo($this->at('2026-10-23 16:00')); // Friday afternoon
        $ticket = $this->ticket();
        $this->travelTo($this->at('2026-10-26 09:00')); // Monday morning: 2 business hours used

        [$clock] = SlaClock::for($ticket->fresh(['sla.calendar', 'status']));
        $this->assertSame(['running', 120], [$clock['state'], $clock['minutes']]);
        $this->assertEquals($this->at('2026-10-26 11:00'), $clock['due']);

        // Around the clock it would long be overdue.
        $sla->update(['calendar_id' => null]);
        [$clock] = SlaClock::for($ticket->fresh(['sla.calendar', 'status']));
        $this->assertSame('overdue', $clock['state']);
    }

    public function test_admins_manage_calendars(): void
    {
        $admin = User::factory()->admin()->create(['mfa_enabled' => false]);
        $this->actingAs($admin)->get(route('admin.calendars.edit', $this->lux))->assertOk()->assertSee('Easter Monday')->assertSee('value="13:00"', false);

        $form = ['name' => 'Weekend shift', 'timezone' => 'Europe/Luxembourg', 'hours' => [6 => [['09:00', '18:00']], 7 => [['09:00', '13:00']]], 'holidays' => "12-25 Christmas\neaster Easter Sunday"];
        $this->actingAs($admin)->post(route('admin.calendars.store'), $form)->assertSessionHasNoErrors();
        $hours = Calendar::where('name', 'Weekend shift')->sole()->hours;
        ksort($hours);
        $this->assertSame(['1' => [], '2' => [], '3' => [], '4' => [], '5' => [], '6' => [['09:00', '18:00']], '7' => [['09:00', '13:00']]], $hours);

        $this->actingAs($admin)->post(route('admin.calendars.store'), ['name' => 'Z', 'holidays' => '25.12. Christmas'] + $form)->assertSessionHasErrors('holidays');
        $this->actingAs($admin)->post(route('admin.calendars.store'), ['name' => 'X', 'hours' => [1 => [['17:00', '08:00']]]] + $form)->assertSessionHasErrors('hours.1.0.0');
        $this->actingAs($admin)->post(route('admin.calendars.store'), ['name' => 'Y', 'hours' => []] + $form)->assertSessionHasErrors('hours');
        $this->actingAs($this->operator)->get(route('admin.calendars.index'))->assertForbidden();
    }
}
