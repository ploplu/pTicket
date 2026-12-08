<?php

namespace Tests\Feature\Tickets;

use App\Enums\TicketState;
use App\Models\Group;
use App\Models\MailAccount;
use App\Models\Queue;
use App\Models\Ticket;
use App\Models\TicketStatus;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InstalledApp;
use Tests\TestCase;

abstract class TicketTestCase extends TestCase
{
    use InstalledApp;

    protected Queue $general;

    protected Queue $billing;

    protected User $operator;

    protected User $customer;

    /** The account test tickets "arrived" on: no SMTP server of its own, so mail goes through the test mailer. */
    protected MailAccount $inbox;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

        $this->general = Queue::where('name', 'General')->firstOrFail();
        $this->billing = Queue::create(['name' => 'Billing']);

        $this->operator = User::factory()->operator()->create(['name' => 'Olivia Operator', 'mfa_enabled' => false]);
        $this->operator->groups()->attach(Group::where('name', 'Support')->first()); // Support -> General

        $this->customer = User::factory()->create(['name' => 'Carl Customer', 'email' => 'carl@customer.example']);
        $this->inbox = MailAccount::create(['name' => 'Inbox', 'email' => 'inbox@helpdesk.example', 'active' => false]);
    }

    protected function ticket(array $attributes = [], TicketState $state = TicketState::New): Ticket
    {
        static $sequence = 0;
        $sequence++;

        return Ticket::create($attributes + [
            'number' => '20261020-'.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT),
            'subject' => "Ticket {$sequence}",
            'queue_id' => $this->general->id,
            'status_id' => TicketStatus::forState($state)->id,
            'customer_id' => $this->customer->id,
            'mail_account_id' => $this->inbox->id,
            'last_activity_at' => now(),
        ]);
    }

    protected function inbound(Ticket $ticket, array $attributes = []): \App\Models\TicketArticle
    {
        return $ticket->articles()->create($attributes + [
            'type' => 'inbound',
            'from' => 'Carl Customer <carl@customer.example>',
            'to' => 'support@helpdesk.example',
            'subject' => $ticket->subject,
            'body_text' => 'My printer is on fire.',
            'message_id' => uniqid('in-').'@customer.example',
        ]);
    }
}
