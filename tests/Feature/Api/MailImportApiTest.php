<?php

namespace Tests\Feature\Api;

use App\Enums\TicketState;
use App\Models\ApiKey;
use App\Models\AuditLog;
use App\Models\PrefilterRule;
use App\Models\Ticket;
use Illuminate\Http\UploadedFile;
use Tests\Feature\Tickets\TicketTestCase;

class MailImportApiTest extends TicketTestCase
{
    private string $key;

    protected function setUp(): void
    {
        parent::setUp();
        [, $this->key] = ApiKey::generate($this->operator, 'Thunderbird', ApiKey::SCOPES);
    }

    private function eml(string $subject = 'Printer on fire', string $messageId = '<abc123@customer.example>'): UploadedFile
    {
        $raw = implode("\r\n", [
            'From: "Carl Customer" <carl@customer.example>',
            'To: support@helpdesk.example',
            "Subject: {$subject}",
            "Message-ID: {$messageId}",
            'Date: Fri, 30 Oct 2026 10:00:00 +0100',
            'MIME-Version: 1.0',
            'Content-Type: multipart/mixed; boundary="b1"',
            '',
            '--b1',
            'Content-Type: text/plain; charset=utf-8',
            '',
            'It is really burning.',
            '--b1',
            'Content-Type: text/plain; name="log.txt"',
            'Content-Disposition: attachment; filename="log.txt"',
            '',
            'smoke detected',
            '--b1--',
            '',
        ]);

        return UploadedFile::fake()->createWithContent('message.eml', $raw);
    }

    private function import(array $fields = [], ?string $key = null)
    {
        return $this->withHeader('X-Api-Key', $key ?? $this->key)
            ->post('/api/v1/mail/import', $fields + ['message' => $this->eml()], ['Accept' => 'application/json']);
    }

    public function test_import_creates_a_ticket_with_attachments(): void
    {
        $response = $this->import()->assertCreated()
            ->assertJsonPath('result', 'created')
            ->assertJsonPath('data.subject', 'Printer on fire')
            ->assertJsonPath('data.queue.id', $this->general->id);

        $ticket = Ticket::findOrFail($response->json('data.id'));
        $this->assertSame(route('tickets.show', $ticket), $response->json('data.web_url'));
        $this->assertSame('carl@customer.example', $ticket->customer->email);
        $this->assertSame(['log.txt'], $ticket->articles()->first()->attachments->pluck('filename')->all());
        $this->assertTrue(AuditLog::where('action', 'ticket.mail_imported')->exists());
    }

    public function test_duplicate_message_returns_409_with_the_ticket(): void
    {
        $id = $this->import()->assertCreated()->json('data.id');

        $this->import()->assertStatus(409)->assertJsonPath('result', 'duplicate')->assertJsonPath('data.id', $id);
        $this->assertSame(1, Ticket::count());

        $this->getJson('/api/v1/tickets?message_id='.urlencode('<abc123@customer.example>'))
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $id);
        $this->getJson('/api/v1/tickets?message_id=other@x')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_import_onto_an_existing_ticket_appends_an_article(): void
    {
        $ticket = $this->ticket(state: TicketState::Closed);

        $this->import(['ticket' => $ticket->number])->assertOk()
            ->assertJsonPath('result', 'appended')
            ->assertJsonPath('data.id', $ticket->id);

        $this->assertSame(1, $ticket->articles()->count());
        $this->assertSame(TicketState::Open, $ticket->fresh()->state());
    }

    public function test_the_prefilter_never_trashes_a_manual_import(): void
    {
        PrefilterRule::create([
            'name' => 'Burn', 'conditions' => [['field' => 'subject', 'type' => 'contains', 'pattern' => 'fire']],
            'actions' => [['type' => 'trash']], 'active' => true, 'stop_processing' => true,
        ]);

        $this->import()->assertCreated()->assertJsonPath('result', 'created');
        $this->assertNotSame(TicketState::Deleted, Ticket::first()->state());
    }

    public function test_queue_access_is_enforced(): void
    {
        $this->import(['queue_id' => $this->billing->id])->assertUnprocessable()->assertJsonValidationErrors('queue_id');

        $foreign = $this->ticket(['queue_id' => $this->billing->id]);
        $this->import(['ticket' => $foreign->number])->assertForbidden();
        $this->assertSame(0, $foreign->articles()->count());
    }

    public function test_unknown_ticket_and_bad_files(): void
    {
        $this->import(['ticket' => '99999999-9999'])->assertNotFound();
        $this->import(['message' => 'not a file'])->assertUnprocessable()->assertJsonValidationErrors('message');
    }

    public function test_read_only_keys_cannot_import(): void
    {
        [, $readOnly] = ApiKey::generate($this->operator, 'ro', ['tickets:read']);

        $this->import(key: $readOnly)->assertForbidden();
    }

    public function test_me_describes_the_key(): void
    {
        $this->withHeader('X-Api-Key', $this->key)->getJson('/api/v1/me')->assertOk()
            ->assertJsonPath('data.user.email', $this->operator->email)
            ->assertJsonPath('data.key.name', 'Thunderbird')
            ->assertJsonPath('data.queues.0.id', $this->general->id);

        $this->flushHeaders()->getJson('/api/v1/me')->assertUnauthorized();
    }
}
