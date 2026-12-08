<?php

namespace Tests\Feature\Security;

use App\Models\Group;
use App\Models\Queue;
use App\Models\Ticket;
use App\Models\TicketStatus;
use App\Models\User;
use Tests\Concerns\InstalledApp;
use Tests\TestCase;

class TicketAccessTest extends TestCase
{
    use InstalledApp;

    private function ticket(Queue $queue, ?User $customer = null): Ticket
    {
        return Ticket::create([
            'number' => uniqid(),
            'subject' => 'Help',
            'queue_id' => $queue->id,
            'status_id' => TicketStatus::where('slug', 'new')->value('id'),
            'customer_id' => $customer?->id,
        ]);
    }

    public function test_queue_access_follows_group_mapping_including_child_queues(): void
    {
        $sales = Queue::create(['name' => 'Sales']);
        $salesEu = Queue::create(['name' => 'Sales EU', 'parent_id' => $sales->id]);
        $salesLu = Queue::create(['name' => 'Sales LU', 'parent_id' => $salesEu->id]);
        $billing = Queue::create(['name' => 'Billing']);

        $group = Group::create(['name' => 'Sales team']);
        $group->queues()->attach($sales);

        $operator = User::factory()->operator()->create();
        $operator->groups()->attach($group);

        $this->assertEqualsCanonicalizing([$sales->id, $salesEu->id, $salesLu->id], $operator->accessibleQueueIds());

        $this->assertTrue($operator->can('update', $this->ticket($salesLu)));
        $this->assertFalse($operator->can('view', $this->ticket($billing)));

        $admin = User::factory()->admin()->create();
        $this->assertTrue($admin->can('update', $this->ticket($billing)));
    }

    public function test_operator_without_groups_sees_nothing(): void
    {
        $operator = User::factory()->operator()->create();

        $this->assertSame([], $operator->accessibleQueueIds());
        $this->assertFalse($operator->can('view', $this->ticket(Queue::first())));
    }

    public function test_customers_only_see_their_own_tickets(): void
    {
        $queue = Queue::first();
        $alice = User::factory()->create();
        $bob = User::factory()->create();

        $this->assertTrue($alice->can('view', $this->ticket($queue, $alice)));
        $this->assertTrue($alice->can('reply', $this->ticket($queue, $alice)));
        $this->assertFalse($alice->can('view', $this->ticket($queue, $bob)));
        $this->assertFalse($alice->can('update', $this->ticket($queue, $alice)));
        $this->assertFalse($alice->can('viewAny', Ticket::class));
    }

    public function test_admin_gate(): void
    {
        $this->assertTrue(User::factory()->admin()->create()->can('admin'));
        $this->assertFalse(User::factory()->operator()->create()->can('admin'));
    }
}
