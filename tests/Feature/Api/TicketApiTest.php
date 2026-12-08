<?php

namespace Tests\Feature\Api;

use App\Enums\TicketState;
use App\Events\TicketCreated;
use App\Models\ApiKey;
use App\Models\CustomField;
use App\Models\Ticket;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Support\Facades\Event;
use Symfony\Component\Mailer\SentMessage;
use Tests\Feature\Tickets\TicketTestCase;

class TicketApiTest extends TicketTestCase
{
    private string $key;

    protected function setUp(): void
    {
        parent::setUp();
        [, $this->key] = ApiKey::generate($this->operator, 'CRM', ApiKey::SCOPES);
    }

    private function api(?string $key = null): static
    {
        return $this->withHeader('X-Api-Key', $key ?? $this->key);
    }

    public function test_requests_without_a_valid_key_are_rejected(): void
    {
        $this->getJson('/api/v1/tickets')->assertUnauthorized()->assertJson(['message' => 'Invalid or missing API key.']);
        $this->api('tk_abcdefgh_'.str_repeat('x', 40))->getJson('/api/v1/tickets')->assertUnauthorized();
        $this->api('garbage')->getJson('/api/v1/tickets')->assertUnauthorized();
    }

    public function test_bearer_token_is_accepted(): void
    {
        $this->withToken($this->key)->getJson('/api/v1/tickets')->assertOk();
    }

    public function test_revoked_expired_and_customer_keys_do_not_work(): void
    {
        [$revoked, $revokedPlain] = ApiKey::generate($this->operator, 'old', ApiKey::SCOPES);
        $revoked->forceFill(['revoked_at' => now()])->save();
        [, $expiredPlain] = ApiKey::generate($this->operator, 'exp', ApiKey::SCOPES, now()->subDay());
        [, $customerPlain] = ApiKey::generate($this->customer, 'cust', ApiKey::SCOPES);

        foreach ([$revokedPlain, $expiredPlain, $customerPlain] as $plain) {
            $this->api($plain)->getJson('/api/v1/tickets')->assertUnauthorized();
        }
    }

    public function test_only_a_hash_of_the_secret_is_stored(): void
    {
        $secret = substr($this->key, 12);
        $stored = ApiKey::first();

        $this->assertSame(hash('sha256', $secret), $stored->key_hash);
        $this->assertStringNotContainsString($secret, json_encode($stored->getAttributes()));
    }

    public function test_scopes_are_enforced(): void
    {
        [, $readOnly] = ApiKey::generate($this->operator, 'ro', ['tickets:read']);

        $this->api($readOnly)->getJson('/api/v1/tickets')->assertOk();
        $this->api($readOnly)->postJson('/api/v1/tickets', [])->assertForbidden();
    }

    public function test_create_ticket(): void
    {
        Event::fake([TicketCreated::class]);
        $field = CustomField::create(['key' => 'order_no', 'label' => 'Order number']);

        $response = $this->api()->postJson('/api/v1/tickets', [
            'customer_email' => 'Webshop.Buyer@Example.com',
            'customer_name' => 'Web Buyer',
            'subject' => 'Order not delivered',
            'body' => 'Order 4711 never arrived.',
            'priority' => 2,
            'fields' => ['order_no' => '4711', 'unknown' => 'ignored'],
        ])->assertCreated();

        $ticket = Ticket::firstOrFail();
        $response->assertHeader('Location', route('api.tickets.show', $ticket->id))
            ->assertJsonPath('data.number', $ticket->number)
            ->assertJsonPath('data.source', 'api')
            ->assertJsonPath('data.status.state', 'new')
            ->assertJsonPath('data.queue.id', $this->general->id)
            ->assertJsonPath('data.customer.email', 'webshop.buyer@example.com')
            ->assertJsonPath('data.fields.order_no', '4711');

        $this->assertSame('inbound', $ticket->articles->first()->type); // the customer's own words, visible in the portal
        Event::assertDispatched(TicketCreated::class);
    }

    public function test_create_with_only_the_required_fields(): void
    {
        $this->api()->postJson('/api/v1/tickets', ['customer_email' => 'min@example.com', 'subject' => 'Minimal', 'body' => 'Hi'])
            ->assertCreated()
            ->assertJsonPath('data.customer.name', 'min')
            ->assertJsonPath('data.priority', 3);
    }

    public function test_create_validates_and_respects_queue_access(): void
    {
        $this->api()->postJson('/api/v1/tickets', ['subject' => 'x'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['customer_email', 'body']);

        $this->api()->postJson('/api/v1/tickets', [
            'customer_email' => 'a@example.com', 'subject' => 'x', 'body' => 'x', 'queue_id' => $this->billing->id,
        ])->assertUnprocessable()->assertJsonValidationErrors(['queue_id']);
    }

    public function test_list_is_limited_to_accessible_queues_and_filterable(): void
    {
        $this->ticket(['subject' => 'Visible']);
        $this->ticket(['subject' => 'Closed one'], TicketState::Closed);
        $this->ticket(['subject' => 'Billing only', 'queue_id' => $this->billing->id]);

        $subjects = fn ($response) => collect($response->json('data'))->pluck('subject')->all();

        $all = $this->api()->getJson('/api/v1/tickets')->assertOk();
        $this->assertEqualsCanonicalizing(['Visible', 'Closed one'], $subjects($all));
        $all->assertJsonPath('meta.total', 2);

        $this->assertSame(['Visible'], $subjects($this->api()->getJson('/api/v1/tickets?state=active')));
        $this->assertSame(['Closed one'], $subjects($this->api()->getJson('/api/v1/tickets?state=closed')));
        $this->assertSame([], $subjects($this->api()->getJson('/api/v1/tickets?customer_email=nobody@example.com')));
    }

    public function test_show_by_id_or_number_with_articles(): void
    {
        $ticket = $this->ticket();
        $this->inbound($ticket);
        $ticket->articles()->create(['type' => 'note', 'body_text' => 'internal']);
        $foreign = $this->ticket(['queue_id' => $this->billing->id]);

        $this->api()->getJson("/api/v1/tickets/{$ticket->number}")
            ->assertOk()
            ->assertJsonPath('data.id', $ticket->id)
            ->assertJsonCount(2, 'data.articles')
            ->assertJsonPath('data.articles.1.internal', true);

        $this->api()->getJson("/api/v1/tickets/{$ticket->id}")->assertOk();
        $this->api()->getJson("/api/v1/tickets/{$foreign->id}")->assertForbidden();
        $this->api()->getJson('/api/v1/tickets/99999')->assertNotFound()->assertJsonStructure(['message']);
    }

    public function test_update_ticket(): void
    {
        $ticket = $this->ticket();

        $this->api()->patchJson("/api/v1/tickets/{$ticket->id}", ['status' => 'open', 'priority' => 1, 'owner_id' => $this->operator->id])
            ->assertOk()
            ->assertJsonPath('data.status.slug', 'open')
            ->assertJsonPath('data.priority', 1)
            ->assertJsonPath('data.owner.id', $this->operator->id);

        $this->api()->patchJson("/api/v1/tickets/{$ticket->id}", ['owner_id' => null])->assertJsonPath('data.owner', null);

        $ticket->transitionTo(\App\Models\TicketStatus::forState(TicketState::Deleted));
        $this->api()->patchJson("/api/v1/tickets/{$ticket->id}", ['status' => 'open'])
            ->assertUnprocessable()->assertJsonValidationErrors(['status_id']);
    }

    public function test_reply_and_note_via_api(): void
    {
        $ticket = $this->ticket();

        $this->api()->postJson("/api/v1/tickets/{$ticket->id}/articles", [
            'type' => 'reply', 'to' => 'carl@customer.example', 'body' => 'Shipped today.', 'status' => 'closed',
        ])->assertCreated()->assertJsonPath('data.type', 'outbound')->assertJsonPath('data.send_status', 'sent');

        $this->assertCount(1, app('mailer')->getSymfonyTransport()->messages());
        $this->assertSame(TicketState::Closed, $ticket->fresh()->state());

        $this->api()->postJson("/api/v1/tickets/{$ticket->id}/articles", ['type' => 'note', 'body' => 'via CRM'])
            ->assertCreated()->assertJsonPath('data.internal', true);

        $this->api()->postJson("/api/v1/tickets/{$ticket->id}/articles", ['type' => 'reply', 'body' => 'x'])
            ->assertUnprocessable()->assertJsonValidationErrors(['to']);
    }

    public function test_lookup_endpoints(): void
    {
        $this->api()->getJson('/api/v1/queues')->assertOk()->assertJsonPath('data.0.name', 'General')->assertJsonCount(1, 'data');
        $this->api()->getJson('/api/v1/statuses')->assertOk()->assertJsonCount(6, 'data');
    }

    public function test_maintenance_mode_blocks_non_admin_keys(): void
    {
        app(Settings::class)->set('maintenance_mode', true);
        [, $adminKey] = ApiKey::generate(User::factory()->admin()->create(), 'admin', ApiKey::SCOPES);

        $this->api()->getJson('/api/v1/tickets')->assertStatus(503);
        $this->api($adminKey)->getJson('/api/v1/tickets')->assertOk();
    }

    public function test_rate_limit(): void
    {
        config(['ticket.api_rate_limit' => 2]);

        $this->api()->getJson('/api/v1/statuses')->assertOk()->assertHeader('X-RateLimit-Limit', 2);
        $this->api()->getJson('/api/v1/statuses')->assertOk();
        $this->api()->getJson('/api/v1/statuses')->assertTooManyRequests();
    }

    public function test_cli_creates_lists_and_revokes_keys(): void
    {
        $this->artisan('ticket:api-key', ['action' => 'create', '--user' => $this->operator->email, '--name' => 'ERP', '--scopes' => 'tickets:read'])
            ->expectsOutputToContain('cannot be shown again')
            ->assertSuccessful();

        $key = ApiKey::where('name', 'ERP')->firstOrFail();
        $this->assertSame(['tickets:read'], $key->scopes);

        $this->artisan('ticket:api-key', ['action' => 'create', '--user' => $this->customer->email])->assertFailed();
        $this->artisan('ticket:api-key', ['action' => 'create', '--user' => $this->operator->email, '--scopes' => 'admin'])->assertFailed();
        $this->artisan('ticket:api-key', ['action' => 'revoke', 'prefix' => $key->key_prefix])->assertSuccessful();
        $this->assertNotNull($key->fresh()->revoked_at);
        $this->artisan('ticket:api-key')->assertSuccessful();
    }

    public function test_cors_allows_configured_origins_only(): void
    {
        config(['cors.allowed_origins' => ['https://crm.example.com']]);

        $this->options('/api/v1/tickets', [], ['Origin' => 'https://crm.example.com', 'Access-Control-Request-Method' => 'POST'])
            ->assertHeader('Access-Control-Allow-Origin', 'https://crm.example.com');
        // A single allowed origin is always echoed as-is; browsers on any other origin see a mismatch and block.
        $evil = $this->options('/api/v1/tickets', [], ['Origin' => 'https://evil.example', 'Access-Control-Request-Method' => 'POST']);
        $this->assertNotSame('https://evil.example', $evil->headers->get('Access-Control-Allow-Origin'));
        $this->assertNotSame('*', $evil->headers->get('Access-Control-Allow-Origin'));
    }

    public function test_api_cannot_reply_without_a_mail_account(): void
    {
        $ticket = $this->ticket(['mail_account_id' => null, 'source' => 'api']);

        $this->api()->postJson("/api/v1/tickets/{$ticket->id}/articles", ['type' => 'reply', 'to' => 'carl@customer.example', 'body' => 'Hi'])
            ->assertUnprocessable()->assertJsonValidationErrors(['mail']);
        $this->api()->postJson("/api/v1/tickets/{$ticket->id}/articles", ['type' => 'note', 'body' => 'still fine'])->assertCreated();
        $this->assertCount(0, app('mailer')->getSymfonyTransport()->messages());
    }
}
