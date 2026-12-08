<?php

namespace Tests\Feature\Tickets;

use App\Models\Ticket;
use App\Models\User;
use App\Support\Settings;
use App\Support\TicketNumbers;
use Illuminate\Support\Carbon;

class TicketNumbersTest extends TicketTestCase
{
    private function numbers(): TicketNumbers
    {
        return app(TicketNumbers::class);
    }

    public function test_formats_are_checked(): void
    {
        $this->assertNull(TicketNumbers::problem('{year}{month}{day}-{number}', 4));
        $this->assertNull(TicketNumbers::problem('HD-{yy}.{month}/{number}', 5));
        $this->assertSame('admin.numbers.needs_number', TicketNumbers::problem('{year}-{month}', 4));
        $this->assertSame('admin.numbers.needs_number', TicketNumbers::problem('{number}-{number}', 4));
        $this->assertSame('admin.numbers.bad_characters', TicketNumbers::problem('T {number}', 4));
        $this->assertSame('admin.numbers.bad_characters', TicketNumbers::problem('{number}]', 4));
        $this->assertSame('admin.numbers.bad_characters', TicketNumbers::problem('{week}-{number}', 4));
        $this->assertSame('admin.numbers.too_long', TicketNumbers::problem(str_repeat('A', 39).'{number}', 4));
    }

    public function test_the_counter_restarts_with_the_periods_the_format_shows(): void
    {
        $date = Carbon::parse('2026-10-22');
        $this->assertSame('20261022', TicketNumbers::period('{year}{month}{day}-{number}', $date));
        $this->assertSame('202610', TicketNumbers::period('{yy}{month}-{number}', $date));
        $this->assertSame('2026', TicketNumbers::period('{year}-{number}', $date));
        // A day without month and year is no safe period: one counter forever.
        $this->assertSame('', TicketNumbers::period('{day}-{number}', $date));
        $this->assertSame('', TicketNumbers::period('T{number}', $date));

        $this->assertSame('HD-26.10/00007', TicketNumbers::render('HD-{yy}.{month}/{number}', 5, $date, 7));
    }

    public function test_new_numbers_follow_the_format_and_count_up(): void
    {
        $this->travelTo(Carbon::parse('2026-10-22 10:00', 'UTC'));
        app(Settings::class)->set(TicketNumbers::FORMAT_SETTING, 'T-{year}-{number}');
        app(Settings::class)->set(TicketNumbers::DIGITS_SETTING, 3);

        $this->assertSame(['number' => 'T-2026-001', 'number_period' => '2026', 'number_seq' => 1], $this->numbers()->assign());
        Ticket::create($this->numbers()->assign() + ['subject' => 'One', 'status_id' => $this->ticket()->status_id]);
        $this->assertSame('T-2026-002', $this->numbers()->next());

        // A number that is taken anyway is skipped.
        $this->ticket(['number' => 'T-2026-002']);
        $this->assertSame('T-2026-003', $this->numbers()->next());
    }

    public function test_changing_the_format_renumbers_every_ticket_and_keeps_old_numbers(): void
    {
        $admin = User::factory()->admin()->create(['mfa_enabled' => false]);

        $this->travelTo(Carbon::parse('2025-12-30 09:00', 'UTC'));
        $old = $this->ticket(['number' => '20251230-0001', 'subject' => 'Last year']);
        $this->travelTo(Carbon::parse('2026-01-05 09:00', 'UTC'));
        $first = $this->ticket(['number' => '20260105-0001', 'subject' => 'January']);
        $this->travelTo(Carbon::parse('2026-02-01 09:00', 'UTC'));
        $second = $this->ticket(['number' => '20260201-0001', 'subject' => 'February']);

        $this->actingAs($admin)->get(route('admin.numbers.edit'))->assertOk()
            ->assertSee('{year}{month}{day}-{number}')
            ->assertSee(__('admin.numbers.confirm', ['count' => 3]));

        $this->actingAs($admin)->put(route('admin.numbers.update'), ['format' => 'HD-{year}/{number}', 'digits' => 3])
            ->assertRedirect(route('admin.numbers.edit'))->assertSessionHasNoErrors();

        // Counted per year, oldest first.
        $this->assertSame('HD-2025/001', $old->fresh()->number);
        $this->assertSame('HD-2026/001', $first->fresh()->number);
        $this->assertSame('HD-2026/002', $second->fresh()->number);
        $this->assertSame('HD-2026/003', $this->numbers()->next());

        // Old numbers still lead to the ticket: in mail subjects and in the search.
        $this->assertSame($first->id, Ticket::findByNumber('20260105-0001')?->id);
        $this->assertSame('20260105-0001', $this->numbers()->fromSubject('Re: Help [#20260105-0001]'));
        $this->assertSame('HD-2026/002', $this->numbers()->fromSubject('Re: Help [#HD-2026/002]'));
        $this->actingAs($this->operator)->get(route('tickets.index', ['q' => '20260201-0001']))
            ->assertSee('February')->assertDontSee('January');

        // An invalid format is refused and nothing changes.
        $this->actingAs($admin)->put(route('admin.numbers.update'), ['format' => 'HD {number}', 'digits' => 3])->assertSessionHasErrors('format');
        $this->assertSame('HD-2026/001', $first->fresh()->number);
    }

    public function test_only_admins_change_the_format(): void
    {
        $this->actingAs($this->operator)->get(route('admin.numbers.edit'))->assertForbidden();
        $this->actingAs($this->operator)->put(route('admin.numbers.update'), ['format' => '{number}', 'digits' => 4])->assertForbidden();
    }
}
