<?php

namespace Tests\Feature\Admin;

use App\Models\Attachment;
use App\Models\Ticket;
use App\Models\TicketArticle;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

class CustomerDeleteTest extends AdminTestCase
{
    private function ticketWithAttachment(User $customer): array
    {
        $ticket = $this->ticket(['customer_id' => $customer->id]);
        $article = $this->inbound($ticket, ['author_id' => $customer->id]);
        $path = "attachments/{$ticket->id}/{$article->id}/file";
        Storage::disk('local')->put($path, 'data');
        Attachment::create(['ticket_article_id' => $article->id, 'filename' => 'a.txt', 'mime' => 'text/plain', 'size' => 4, 'path' => $path]);

        return [$ticket, $path];
    }

    public function test_deleting_a_customer_removes_their_tickets_and_files(): void
    {
        $spam = User::factory()->create(['name' => 'Spammer', 'email' => 'spam@junk.example']);
        [$ticket, $path] = $this->ticketWithAttachment($spam);
        [$keep, $keepPath] = $this->ticketWithAttachment($this->customer);

        $this->asAdmin()->get(route('admin.customers.edit', $spam))->assertOk()
            ->assertSee(trans_choice('admin.customers.delete_confirm', 1, ['count' => 1, 'name' => 'Spammer', 'email' => 'spam@junk.example']));

        $this->asAdmin()->delete(route('admin.customers.destroy', $spam))
            ->assertRedirect(route('admin.customers.index'))
            ->assertSessionHas('status', trans_choice('admin.customers.deleted', 1, ['count' => 1, 'email' => 'spam@junk.example']));

        $this->assertModelMissing($spam);
        $this->assertModelMissing($ticket);
        $this->assertSame(0, TicketArticle::where('ticket_id', $ticket->id)->count());
        Storage::disk('local')->assertMissing($path);

        $this->assertModelExists($keep);
        Storage::disk('local')->assertExists($keepPath);
    }

    public function test_staff_cannot_be_deleted_as_customers(): void
    {
        $this->asAdmin()->delete(route('admin.customers.destroy', $this->operator))->assertNotFound();
        $this->assertModelExists($this->operator);
    }

    public function test_bulk_delete_asks_first_with_counts(): void
    {
        $a = User::factory()->create(['email' => 'a@junk.example']);
        $b = User::factory()->create(['email' => 'b@junk.example']);
        $this->ticketWithAttachment($a);
        $this->ticketWithAttachment($a);
        $this->ticketWithAttachment($b);

        $this->asAdmin()->get(route('admin.customers.index'))->assertSee('name="action" value="delete"', false);

        $this->asAdmin()->post(route('admin.customers.bulk'), ['action' => 'delete', 'scope' => 'selected', 'ids' => [$a->id, $b->id]])
            ->assertOk()
            ->assertSee(__('admin.customers.bulk_delete_text', ['customers' => '2 customers', 'tickets' => '3 tickets']))
            ->assertSee('name="confirmed" value="1"', false);
        $this->assertModelExists($a);

        $this->asAdmin()->post(route('admin.customers.bulk'), ['action' => 'delete', 'confirmed' => '1', 'scope' => 'selected', 'ids' => [$a->id, $b->id]])
            ->assertSessionHas('status', __('admin.customers.bulk_deleted', ['customers' => '2 customers', 'tickets' => '3 tickets']));

        $this->assertModelMissing($a);
        $this->assertModelMissing($b);
        $this->assertModelExists($this->customer);
        $this->assertSame(0, Ticket::count());
    }

    public function test_bulk_delete_of_everything_matching_the_search_spares_staff(): void
    {
        User::factory()->create(['email' => 'x@junk.example', 'classification' => 'spam']);
        User::factory()->create(['email' => 'y@junk.example', 'classification' => 'spam']);

        $this->asAdmin()->post(route('admin.customers.bulk'), ['action' => 'delete', 'confirmed' => '1', 'scope' => 'all', 'filter_classification' => 'spam'])
            ->assertSessionHas('status');

        $this->assertSame(0, User::where('email', 'like', '%@junk.example')->count());
        $this->assertModelExists($this->customer);
        $this->assertModelExists($this->operator);
        $this->assertModelExists($this->admin);
    }

    public function test_email_can_be_changed(): void
    {
        $this->asAdmin()->put(route('admin.customers.update', $this->customer), $this->form(['email' => '  Carl.New@Customer.Example ']))
            ->assertSessionHasNoErrors()->assertRedirect(route('admin.customers.index'));

        $this->assertSame('carl.new@customer.example', $this->customer->fresh()->email);
    }

    public function test_an_agent_address_is_refused(): void
    {
        $this->asAdmin()->put(route('admin.customers.update', $this->customer), $this->form(['email' => $this->operator->email]))
            ->assertSessionHasErrors(['email' => __('admin.customers.email_staff')]);

        $this->assertSame('carl@customer.example', $this->customer->fresh()->email);
    }

    public function test_an_address_of_another_customer_offers_a_merge(): void
    {
        $other = User::factory()->create(['name' => 'Carl at home', 'email' => 'carl@home.example']);
        $ticket = $this->ticket();
        $article = $this->inbound($ticket, ['author_id' => $this->customer->id]);
        $this->ticket(['customer_id' => $other->id]);

        // First save: nothing changes, the page offers the merge.
        $this->asAdmin()->from(route('admin.customers.edit', $this->customer))
            ->put(route('admin.customers.update', $this->customer), $this->form(['email' => 'carl@home.example']))
            ->assertRedirect(route('admin.customers.edit', $this->customer))
            ->assertSessionHas('merge_with', $other->id);
        $this->assertSame('carl@customer.example', $this->customer->fresh()->email);

        $this->asAdmin()->withSession(['merge_with' => $other->id])->get(route('admin.customers.edit', $this->customer))
            ->assertSee(__('admin.customers.merge', ['name' => 'Carl at home']))->assertSee('name="merge" value="1"', false);

        // Confirmed: tickets and articles move, the duplicate goes.
        $this->asAdmin()->put(route('admin.customers.update', $this->customer), $this->form(['email' => 'carl@home.example', 'merge' => '1']))
            ->assertRedirect(route('admin.customers.edit', $other));

        $this->assertModelMissing($this->customer);
        $this->assertSame($other->id, $ticket->fresh()->customer_id);
        $this->assertSame($other->id, $article->fresh()->author_id);
        $this->assertSame(2, $other->customerTickets()->count());
        $this->assertSame('Carl at home', $other->fresh()->name);
    }

    /** @return array<string, mixed> */
    private function form(array $overrides = []): array
    {
        return $overrides + [
            'name' => 'Carl Customer', 'email' => 'carl@customer.example', 'classification' => 'human', 'is_active' => '1',
        ];
    }
}
