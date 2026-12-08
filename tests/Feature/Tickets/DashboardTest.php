<?php

namespace Tests\Feature\Tickets;

use App\Enums\TicketState;
use App\Models\Ticket;
use App\Models\User;
use App\Support\LocalTime;
use App\Support\Settings;
use App\Support\TicketNumbers;
use App\Tickets\DashboardStats;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;

class DashboardTest extends TicketTestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function backdate(Ticket $ticket, string $created, ?string $firstResponse = null): Ticket
    {
        $ticket->forceFill(['created_at' => $created, 'first_response_at' => $firstResponse])->saveQuietly();

        return $ticket;
    }

    public function test_counts_are_limited_to_accessible_queues(): void
    {
        $this->ticket(['owner_id' => $this->operator->id]);
        $this->ticket([], TicketState::Open);
        $this->ticket([], TicketState::Closed);
        $this->ticket(['queue_id' => $this->billing->id]);

        $stats = new DashboardStats($this->operator);

        $byStatus = $stats->byStatus()->mapWithKeys(fn ($row) => [$row['status']->slug => $row['count']]);
        $this->assertSame(['new' => 1, 'open' => 1, 'paused' => 0, 'pending_close' => 0, 'closed' => 1, 'deleted' => 0], $byStatus->all());

        $this->assertSame(1, $stats->myActiveCount());
        $this->assertSame(1, $stats->unassignedCount());

        $queues = $stats->perQueue();
        $this->assertCount(1, $queues);
        $this->assertSame(['new' => 1, 'open' => 1, 'paused' => 0, 'total' => 2], array_diff_key($queues->first(), ['queue' => 0]));

        $admin = new DashboardStats(User::factory()->admin()->create());
        $this->assertSame(4, $admin->byStatus()->sum('count'));
        $this->assertSame(1, $admin->perQueue()->firstWhere('queue.name', 'Billing')['total']);
    }

    public function test_new_ticket_counts_skip_the_trash(): void
    {
        $now = CarbonImmutable::parse('2026-10-21 15:00'); // a Wednesday
        Carbon::setTestNow($now);

        $this->ticket();                                  // today
        $this->ticket([], TicketState::Deleted);          // spam: not counted
        $this->backdate($this->ticket(), '2026-10-19 09:00'); // Monday, this week
        $this->backdate($this->ticket(), '2026-10-18 09:00'); // Sunday, last week

        $stats = new DashboardStats($this->operator, $now);
        $this->assertSame(1, $stats->newToday());
        $this->assertSame(2, $stats->newThisWeek());
    }

    public function test_day_boundaries_follow_the_display_timezone(): void
    {
        app(Settings::class)->set('timezone', 'Europe/Luxembourg'); // UTC+2 in October
        $now = CarbonImmutable::parse('2026-10-21 00:30', 'Europe/Luxembourg'); // still the 20th in UTC
        Carbon::setTestNow($now);

        $this->backdate($this->ticket(), '2026-10-20 22:15'); // UTC = 00:15 local on the 21st: today
        $this->backdate($this->ticket(), '2026-10-20 21:45'); // UTC = 23:45 local on the 20th: yesterday

        $stats = new DashboardStats($this->operator);
        $this->assertSame(1, $stats->newToday());
        $this->assertSame([1, 1], array_column(array_slice($stats->daily(), -2), 'created'));
        $this->assertSame('2026-10-21 00:15', LocalTime::format(Ticket::orderBy('id')->first()->created_at));
        $this->assertStringStartsWith('20261021-', app(TicketNumbers::class)->next());
    }

    public function test_average_first_response(): void
    {
        $now = CarbonImmutable::parse('2026-10-21 15:00');
        Carbon::setTestNow($now);

        $this->backdate($this->ticket([], TicketState::Open), '2026-10-20 10:00', '2026-10-20 11:00'); // 1 h
        $this->backdate($this->ticket([], TicketState::Closed), '2026-10-20 10:00', '2026-10-20 13:00'); // 3 h
        $this->backdate($this->ticket(), '2026-10-20 10:00'); // unanswered: ignored
        $this->backdate($this->ticket([], TicketState::Closed), '2026-08-01 10:00', '2026-08-05 10:00'); // too old
        $this->backdate($this->ticket(['queue_id' => $this->billing->id], TicketState::Open), '2026-10-20 10:00', '2026-10-21 10:00'); // other queue

        $result = (new DashboardStats($this->operator, $now))->firstResponse();

        $this->assertSame(['seconds' => 7200, 'count' => 2], $result);
        $this->assertSame('2 h 0 min', DashboardStats::duration($result['seconds']));
    }

    public function test_replying_sets_the_first_response(): void
    {
        $ticket = $this->ticket();

        $this->actingAs($this->operator)->post(route('tickets.reply', $ticket), [
            'to' => 'carl@customer.example', 'subject' => 'RE: x', 'body' => 'On it.', 'format' => 'text',
        ])->assertSessionHasNoErrors();

        $this->assertNotNull($ticket->fresh()->first_response_at);
        $this->assertSame(1, (new DashboardStats($this->operator))->firstResponse()['count']);
    }

    public function test_daily_series(): void
    {
        $now = CarbonImmutable::parse('2026-10-21 15:00');
        Carbon::setTestNow($now);

        $this->ticket();
        $closed = $this->backdate($this->ticket([], TicketState::Closed), '2026-10-19 08:00');
        $closed->forceFill(['closed_at' => '2026-10-20 12:00'])->saveQuietly();
        $this->backdate($this->ticket(), '2026-09-01 08:00'); // outside the window

        $daily = collect((new DashboardStats($this->operator, $now))->daily())->keyBy(fn ($d) => $d['date']->toDateString());

        $this->assertCount(DashboardStats::CHART_DAYS, $daily);
        $this->assertSame('2026-10-08', $daily->keys()->first());
        $this->assertSame(1, $daily['2026-10-21']['created']);
        $this->assertSame(1, $daily['2026-10-19']['created']);
        $this->assertSame(1, $daily['2026-10-20']['closed']);
        $this->assertSame(2, $daily->sum('created'));
    }

    public function test_duration_format(): void
    {
        $this->assertSame('–', DashboardStats::duration(null));
        $this->assertSame('< 1 min', DashboardStats::duration(30));
        $this->assertSame('45 min', DashboardStats::duration(45 * 60));
        $this->assertSame('3 h 20 min', DashboardStats::duration(200 * 60));
        $this->assertSame('2 d 4 h', DashboardStats::duration(52 * 3600));
    }

    public function test_dashboard_page_renders(): void
    {
        $this->ticket(['owner_id' => $this->operator->id, 'subject' => 'Printer on fire', 'priority' => 1]);
        $this->ticket(['queue_id' => $this->billing->id, 'subject' => 'Invoice wrong']);

        $this->actingAs($this->operator)->get('/')
            ->assertOk()
            ->assertSee('Printer on fire')
            ->assertDontSee('Invoice wrong')
            ->assertSee(route('tickets.index', ['filter' => 'queue-'.$this->general->id]), false)
            ->assertDontSee(route('tickets.index', ['filter' => 'queue-'.$this->billing->id]), false)
            ->assertSee(__('dashboard.per_queue'));
    }

    private function mailAt(Ticket $ticket, string $at, string $type = 'inbound'): void
    {
        $this->inbound($ticket, ['type' => $type])->forceFill(['created_at' => $at])->saveQuietly();
    }

    public function test_mail_per_queue_for_the_week_and_month(): void
    {
        $now = CarbonImmutable::parse('2026-10-21 15:00'); // a Wednesday
        Carbon::setTestNow($now);

        $general = $this->ticket();
        $this->mailAt($general, '2026-10-19 08:00');             // Monday: week + month
        $this->mailAt($general, '2026-10-19 09:00');
        $this->mailAt($general, '2026-10-20 10:00', 'outbound'); // sent, not in the bars
        $this->mailAt($general, '2026-10-20 11:00', 'note');     // internal: never counted
        $this->mailAt($general, '2026-10-02 10:00');             // month only
        $this->mailAt($general, '2026-09-30 10:00');             // last month: neither
        $this->mailAt($this->ticket([], TicketState::Deleted), '2026-10-19 10:00'); // trash: not counted
        $this->mailAt($this->ticket(['queue_id' => $this->billing->id]), '2026-10-19 10:00'); // not the operator's queue

        $stats = new DashboardStats($this->operator, $now);

        $week = $stats->mail('week');
        $this->assertCount(7, $week['days']);
        $this->assertSame('2026-10-19', $week['days'][0]['date']->toDateString());
        $this->assertSame([0 => 2], $week['days'][0]['queues']);
        $this->assertSame(2, $week['max']);
        $this->assertTrue($week['days'][3]['future']);
        $this->assertSame([['id' => $this->general->id, 'name' => 'General', 'received' => 2, 'sent' => 1, 'color' => 0]], $week['queues']);

        $month = $stats->mail('month');
        $this->assertCount(31, $month['days']);
        $this->assertSame(3, $month['received']);
        $this->assertSame(1, $month['sent']);

        // Admins see every queue, each with its own colour.
        $all = (new DashboardStats(User::factory()->admin()->create(), $now))->mail('week');
        $this->assertSame(['General', 'Billing'], array_column($all['queues'], 'name'));
        $this->assertSame([0 => 2, 1 => 1], $all['days'][0]['queues']);
    }

    public function test_mail_beyond_the_palette_is_grouped_as_other(): void
    {
        $now = CarbonImmutable::parse('2026-10-21 15:00');
        Carbon::setTestNow($now);

        foreach (range(1, DashboardStats::MAIL_COLORS + 2) as $i) {
            $queue = \App\Models\Queue::create(['name' => "Q{$i}"]);
            $this->mailAt($this->ticket(['queue_id' => $queue->id]), '2026-10-20 10:00');
        }

        $week = (new DashboardStats(User::factory()->admin()->create(), $now))->mail('week');
        $this->assertCount(DashboardStats::MAIL_COLORS + 1, $week['queues']);
        $this->assertSame(['id' => 0, 'received' => 2, 'color' => DashboardStats::MAIL_COLORS], array_intersect_key(end($week['queues']), ['id' => 0, 'received' => 0, 'color' => 0]));
        $this->assertSame(DashboardStats::MAIL_COLORS + 2, $week['days'][1]['total']);
    }

    public function test_dashboard_shows_the_mail_chart(): void
    {
        $this->mailAt($this->ticket(), now()->toDateTimeString());

        $this->actingAs($this->operator)->get('/')
            ->assertOk()
            ->assertSee(__('dashboard.mail_title'))
            ->assertSee('class="mq-0"', false)
            ->assertSee('mail-panel-month', false);
    }

    public function test_operator_without_queues_sees_an_empty_dashboard(): void
    {
        $loner = User::factory()->operator()->create(['mfa_enabled' => false]);
        $this->ticket();

        $this->actingAs($loner)->get('/')->assertOk()->assertSee(__('dashboard.no_queues'));
    }
}
