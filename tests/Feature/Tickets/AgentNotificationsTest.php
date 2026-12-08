<?php

namespace Tests\Feature\Tickets;

use App\Enums\TicketState;
use App\Mail\Inbound\InboundProcessor;
use App\Mail\Inbound\MessageParser;
use App\Models\Group;
use App\Models\TicketStatus;
use App\Models\User;
use App\Notifications\AgentNotice;
use Illuminate\Support\Facades\Notification;

class AgentNotificationsTest extends TicketTestCase
{
    private User $colleague;

    protected function setUp(): void
    {
        parent::setUp();
        $this->colleague = User::factory()->operator()->create(['name' => 'Carla Colleague', 'mfa_enabled' => false]);
        $this->colleague->groups()->attach(Group::where('name', 'Support')->first());
    }

    private function customerMail($ticket, string $id): void
    {
        $raw = "From: carl@customer.example\r\nTo: inbox@helpdesk.example\r\nSubject: Re: [#{$ticket->number}]\r\nMessage-ID: <{$id}@customer.example>\r\n\r\nAny news?";
        app(InboundProcessor::class)->process($this->inbox, app(MessageParser::class)->fromRaw($raw));
    }

    public function test_assignment_reply_and_pending_reminder(): void
    {
        Notification::fake();
        $ticket = $this->ticket();

        // Assigned by a colleague: notified (and by mail, the default); taking it yourself: not.
        $this->actingAs($this->colleague)->patch(route('tickets.update', $ticket), ['owner_id' => $this->operator->id]);
        Notification::assertSentTo($this->operator, AgentNotice::class, fn ($n, $channels) => $n->kind === 'assigned' && $channels === ['database', 'mail']);
        $this->actingAs($this->colleague)->patch(route('tickets.update', $ticket), ['owner_id' => $this->colleague->id]);
        Notification::assertNotSentTo($this->colleague, AgentNotice::class);

        // The customer answers: the owner is told (in the app only, by default).
        $this->customerMail($ticket, 'r1');
        Notification::assertSentTo($this->colleague, AgentNotice::class, fn ($n, $channels) => $n->kind === 'reply' && $channels === ['database']);

        // The reminder is due: the owner is told.
        $this->actingAs($this->colleague)->patch(route('tickets.update', $ticket), ['status_id' => TicketStatus::forState(TicketState::Paused)->id]);
        $this->travel(25)->hours();
        $this->artisan('ticket:time-events');
        Notification::assertSentTo($this->colleague, AgentNotice::class, fn ($n) => $n->kind === 'pending');
    }

    public function test_mentions_and_followers(): void
    {
        Notification::fake();
        $ticket = $this->ticket(['owner_id' => $this->operator->id]);
        $outsider = User::factory()->operator()->create(); // cannot see the ticket

        $this->actingAs($this->operator)->get(route('tickets.show', $ticket))->assertSee('name="mention_ids[]" value="'.$this->colleague->id.'"', false);
        $this->post(route('tickets.note', $ticket), ['format' => 'text', 'body' => 'Can you check the printer?', 'mention_ids' => [$this->colleague->id, $outsider->id]])
            ->assertSessionHasNoErrors();

        $this->assertSame("@Carla Colleague\nCan you check the printer?", $ticket->articles()->where('type', 'note')->value('body_text'));
        Notification::assertSentTo($this->colleague, AgentNotice::class, fn ($n) => $n->kind === 'mention');
        Notification::assertNotSentTo([$outsider, $this->operator], AgentNotice::class);
        $this->assertTrue($ticket->followers()->whereKey($this->colleague->id)->exists()); // mentioned: follows now

        // As a follower, the colleague hears about the next note and customer answer.
        $this->post(route('tickets.note', $ticket), ['format' => 'text', 'body' => 'Fixed.']);
        Notification::assertSentTo($this->colleague, AgentNotice::class, fn ($n) => $n->kind === 'note');
        $this->customerMail($ticket, 'r2');
        Notification::assertSentTo($this->colleague, AgentNotice::class, fn ($n) => $n->kind === 'reply');

        // Unfollow.
        $this->actingAs($this->colleague)->post(route('tickets.follow', $ticket))->assertSessionHas('status', __('notifications.unfollowed'));
        $this->assertFalse($ticket->followers()->whereKey($this->colleague->id)->exists());
    }

    public function test_bell_list_and_mail_preferences(): void
    {
        $ticket = $this->ticket();
        $this->actingAs($this->colleague)->patch(route('tickets.update', $ticket), ['owner_id' => $this->operator->id]);

        $this->actingAs($this->operator)->get(route('tickets.index'))->assertSee('<span class="bell-count" aria-hidden="true">1</span>', false);
        $page = $this->get(route('notifications.index'))->assertOk()->assertSee(__('notifications.kinds.assigned', ['actor' => 'Carla Colleague']));

        $id = $this->operator->notifications()->value('id');
        $this->post(route('notifications.open', $id))->assertRedirect(route('tickets.show', $ticket));
        $this->assertSame(0, $this->operator->unreadNotifications()->count());

        // Mail only for mentions.
        $this->put(route('account.notifications.update'), ['mail' => ['mention' => '1']])->assertSessionHasNoErrors();
        $fresh = $this->operator->fresh();
        $this->assertTrue($fresh->wantsNotificationMail('mention'));
        $this->assertFalse($fresh->wantsNotificationMail('assigned'));

        // Others' notifications cannot be opened.
        $this->actingAs($this->colleague)->post(route('notifications.open', $id))->assertNotFound();
    }
}
