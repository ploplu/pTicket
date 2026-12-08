<?php

namespace Tests\Feature\Mail;

use App\Enums\TicketState;
use App\Enums\UserClassification;
use App\Jobs\SendArticleMail;
use App\Mail\Outbound\OutboundMailer;
use App\Models\NotificationTemplate;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\Bus;

class AutoReplyTest extends InboundTestCase
{
    private NotificationTemplate $template;

    protected function setUp(): void
    {
        parent::setUp();
        Bus::fake([SendArticleMail::class]);

        $this->template = NotificationTemplate::create([
            'name' => 'Received',
            'subject' => 'We received: {{ticket.subject}}',
            'body' => "Hello {{customer.name}},\nyour ticket {{ticket.number}} is in {{queue.name}}.{{agent.name}}",
        ]);
        $this->account->update(['footer' => '-- {{app.name}} support']);
    }

    private function enable(): void
    {
        $this->general->update(['auto_reply_template_id' => $this->template->id]);
    }

    public function test_nothing_is_sent_without_a_template(): void
    {
        $this->receive('new-ticket.eml');

        $this->assertSame(['inbound'], Ticket::first()->articles->pluck('type')->all());
        Bus::assertNotDispatched(SendArticleMail::class);
    }

    public function test_new_mail_tickets_get_the_automatic_answer(): void
    {
        $this->enable();
        $this->receive('new-ticket.eml');
        $ticket = Ticket::first();

        $answer = $ticket->articles()->where('type', 'outbound')->sole();
        $this->assertTrue($answer->auto_reply);
        $this->assertNull($answer->author_id);
        $this->assertSame('alice@customer.example', $answer->to);
        $this->assertSame("We received: Printer broken [#{$ticket->number}]", $answer->subject);
        $this->assertSame("Hello Alice Müller,\nyour ticket {$ticket->number} is in General.\n\n-- Helpdesk support", $answer->body_text);
        $this->assertSame('new-1@customer.example', $answer->in_reply_to);
        Bus::assertDispatched(SendArticleMail::class, fn ($job) => $job->article->is($answer));

        // The ticket itself is untouched: still new, unassigned, not answered by anyone.
        $ticket->refresh();
        $this->assertSame(TicketState::New, $ticket->state());
        $this->assertNull($ticket->owner_id);
        $this->assertNull($ticket->first_response_at);

        // Marked as an automatic answer, so the customer's system does not answer it.
        $email = app(OutboundMailer::class)->build($answer, $this->account);
        $this->assertSame('auto-replied', $email->getHeaders()->get('Auto-Submitted')->getBodyAsString());

        // Labelled in the timeline.
        $staff = User::factory()->admin()->create(['mfa_enabled' => false]);
        $this->actingAs($staff)->get(route('tickets.show', $ticket))->assertSee(__('tickets.auto_reply'));

        // Replies to an existing ticket are not answered again.
        $this->receive('reply-tag.eml', ['{NUMBER}' => $ticket->number]);
        $this->assertSame(1, $ticket->articles()->where('type', 'outbound')->count());
    }

    public function test_never_to_automatic_mail_or_non_humans(): void
    {
        $this->enable();

        $this->receive('autoreply.eml');
        $this->receive('newsletter.eml');
        $this->receive('spam.eml');

        Bus::assertNotDispatched(SendArticleMail::class);

        User::factory()->create(['email' => 'alice@customer.example', 'classification' => UserClassification::NonHuman]);
        $this->receive('new-ticket.eml');
        Bus::assertNotDispatched(SendArticleMail::class);
    }

    public function test_at_most_three_an_hour_per_address(): void
    {
        $this->enable();

        foreach (range(1, 5) as $i) {
            $this->receive('new-ticket.eml', ['<new-1@customer.example>' => "<new-loop-{$i}@customer.example>"]);
        }

        $this->assertSame(5, Ticket::count());
        Bus::assertDispatchedTimes(SendArticleMail::class, 3);

        $this->travel(61)->minutes();
        $this->receive('new-ticket.eml', ['<new-1@customer.example>' => '<new-later@customer.example>']);
        Bus::assertDispatchedTimes(SendArticleMail::class, 4);
    }

    public function test_tickets_created_by_staff_get_no_automatic_answer(): void
    {
        $this->enable();
        $operator = User::factory()->admin()->create(['mfa_enabled' => false]);

        $this->actingAs($operator)->post(route('tickets.store'), [
            'source' => 'phone', 'customer_email' => 'caller@example.com', 'subject' => 'Called',
            'queue_id' => $this->general->id, 'priority' => 3, 'format' => 'text', 'body' => 'x',
        ])->assertSessionHasNoErrors();

        Bus::assertNotDispatched(SendArticleMail::class);
    }

    public function test_admins_pick_the_template_on_the_queue(): void
    {
        $admin = User::factory()->admin()->create(['mfa_enabled' => false]);

        $this->actingAs($admin)->put(route('admin.queues.update', $this->general), [
            'name' => 'General', 'position' => '0', 'auto_reply_template_id' => (string) $this->template->id,
        ])->assertSessionHasNoErrors();
        $this->assertSame($this->template->id, $this->general->fresh()->auto_reply_template_id);

        $this->actingAs($admin)->get(route('admin.templates.index'))->assertSee(__('admin.templates.auto_reply_of').': General');
        $this->actingAs($admin)->delete(route('admin.templates.destroy', $this->template))->assertSessionHasErrors('template');

        // "No automatic answer" switches it off again.
        $this->actingAs($admin)->put(route('admin.queues.update', $this->general), ['name' => 'General', 'position' => '0', 'auto_reply_template_id' => ''])
            ->assertSessionHasNoErrors();
        $this->assertNull($this->general->fresh()->auto_reply_template_id);
    }
}
