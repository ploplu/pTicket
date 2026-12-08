<?php

namespace Tests\Feature\Tickets;

use App\Enums\TicketState;
use App\Mail\RuleMail;
use App\Models\EventRule;
use App\Models\Sla;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

class TimeEventsTest extends TicketTestCase
{
    private function rule(string $trigger, array $conditions = [], ?int $hours = null): EventRule
    {
        $rule = EventRule::create(['name' => $trigger, 'trigger' => $trigger, 'hours' => $hours, 'conditions' => $conditions]);
        $rule->actions()->create(['type' => 'send_mail', 'config' => ['to' => 'team@helpdesk.example', 'subject' => "{$trigger} {{ticket.number}}", 'body' => 'x']]);

        return $rule;
    }

    private function tick(): void
    {
        $this->artisan('ticket:time-events')->assertSuccessful();
    }

    public function test_sla_warning_and_breach_fire_once_per_clock(): void
    {
        Mail::fake();
        $this->travelTo(now()->startOfHour());
        $sla = Sla::create(['name' => 'Gold', 'first_response_hours' => 4, 'solution_hours' => 48]);
        $this->general->update(['sla_id' => $sla->id]);
        $this->rule('sla_warning', [['field' => 'sla_metric', 'operator' => 'equals', 'value' => 'first_response']]);
        $this->rule('sla_breached');
        $ticket = $this->ticket();

        $this->tick();
        Mail::assertNothingQueued();

        $this->travel(200)->minutes(); // 40 min left of 4 h: due soon
        $this->tick();
        $this->tick();
        Mail::assertQueuedCount(1);
        Mail::assertQueued(RuleMail::class, fn ($m) => $m->mailSubject === "sla_warning {$ticket->number}");

        $this->travel(1)->hours(); // overdue
        $this->tick();
        $this->tick();
        Mail::assertQueuedCount(2);
        Mail::assertQueued(RuleMail::class, fn ($m) => $m->mailSubject === "sla_breached {$ticket->number}");

        // Solved tickets are left alone.
        $ticket->transitionTo(\App\Models\TicketStatus::forState(TicketState::Closed));
        $this->travel(3)->days();
        $this->tick();
        Mail::assertQueuedCount(2);
    }

    public function test_the_update_clock_warns_again_after_each_answer(): void
    {
        Mail::fake();
        $this->travelTo(now()->startOfHour());
        $this->general->update(['sla_id' => Sla::create(['name' => 'Updates', 'update_hours' => 2])->id]);
        $this->rule('sla_breached');
        $ticket = $this->ticket([], TicketState::Open);
        $ticket->forceFill(['first_response_at' => now(), 'last_update_at' => now()])->save();

        $this->travel(3)->hours();
        $this->tick();
        Mail::assertQueuedCount(1);

        $this->actingAs($this->operator)->post(route('tickets.reply', $ticket), ['to' => 'carl@customer.example', 'format' => 'text', 'body' => 'Update']);
        $this->travel(3)->hours();
        $this->tick();
        Mail::assertQueuedCount(2);
    }

    public function test_idle_tickets_once_per_quiet_period(): void
    {
        Mail::fake();
        $this->rule('ticket_idle', [], 24);
        $ticket = $this->ticket();
        $this->ticket([], TicketState::Paused); // waiting: not idle

        $this->travel(23)->hours();
        $this->tick();
        Mail::assertNothingQueued();

        $this->travel(2)->hours();
        $this->tick();
        $this->tick();
        Mail::assertQueuedCount(1);

        // Activity starts a new quiet period.
        $ticket->forceFill(['last_activity_at' => now()])->save();
        $this->travel(25)->hours();
        $this->tick();
        Mail::assertQueuedCount(2);
    }

    public function test_rule_form_needs_hours_for_idle_rules(): void
    {
        $admin = User::factory()->admin()->create(['mfa_enabled' => false]);
        $base = ['name' => 'Idle', 'trigger' => 'ticket_idle', 'position' => '0', 'active' => '1', 'actions' => [['type' => 'set_priority', 'priority' => '2']]];

        $this->actingAs($admin)->post(route('admin.event-rules.store'), $base)->assertSessionHasErrors('hours');
        $this->actingAs($admin)->post(route('admin.event-rules.store'), $base + ['hours' => '48'])->assertSessionHasNoErrors();
        $this->assertSame(48, EventRule::where('name', 'Idle')->value('hours'));
        $this->actingAs($admin)->get(route('admin.event-rules.create'))->assertSee(__('admin.events.triggers.sla_breached'));
    }
}
