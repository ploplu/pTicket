<?php

namespace Tests\Feature\Admin;

use App\Enums\UserClassification;
use App\Models\User;

class CustomerBulkTest extends AdminTestCase
{
    private function customer(string $email, array $attributes = []): User
    {
        return User::factory()->create($attributes + ['email' => $email, 'name' => strstr($email, '@', true)]);
    }

    public function test_ticked_customers_are_changed_together(): void
    {
        $a = $this->customer('a@shop.example');
        $b = $this->customer('b@shop.example');
        $c = $this->customer('c@shop.example');

        $this->asAdmin()->get(route('admin.customers.index'))
            ->assertOk()->assertSee('form="customer-bulk"', false)->assertSee('data-select-all', false)
            // The panel waits for a ticked customer.
            ->assertSee('<details class="card bulk-panel" data-bulk-panel  hidden >', false);

        // After a failed change it stays open, so the error and the choices are visible.
        $this->asAdmin()->from(route('admin.customers.index'))->post(route('admin.customers.bulk'), ['scope' => 'selected', 'classification' => 'spam'])
            ->assertSessionHasErrors();
        $this->asAdmin()->withSession(['errors' => (new \Illuminate\Support\ViewErrorBag)->put('default', new \Illuminate\Support\MessageBag(['ids' => 'Tick at least one customer.']))])
            ->get(route('admin.customers.index'))->assertSee('data-bulk-panel  open data-bulk-errors', false);

        $this->asAdmin()->post(route('admin.customers.bulk'), [
            'scope' => 'selected', 'ids' => [$a->id, $b->id], 'classification' => 'newsletter', 'is_active' => '0', 'mfa_enabled' => '',
        ])->assertSessionHas('status', trans_choice('admin.customers.bulk_done', 2, ['count' => 2]));

        foreach ([$a, $b] as $customer) {
            $customer->refresh();
            $this->assertSame(UserClassification::Newsletter, $customer->classification);
            $this->assertFalse($customer->is_active);
        }
        $this->assertSame(UserClassification::Human, $c->fresh()->classification);
        $this->assertTrue($c->fresh()->is_active);
    }

    public function test_everyone_matching_the_search_can_be_changed_across_pages(): void
    {
        foreach (range(1, 30) as $i) {
            $this->customer("promo{$i}@spam.example");
        }
        $keep = $this->customer('real@customer.example');

        $this->asAdmin()->get(route('admin.customers.index', ['q' => 'spam.example']))
            ->assertSee(trans_choice('admin.customers.bulk_all', 30, ['count' => 30]));

        $this->asAdmin()->post(route('admin.customers.bulk'), ['scope' => 'all', 'q' => 'spam.example', 'classification' => 'spam'])
            ->assertSessionHas('status', trans_choice('admin.customers.bulk_done', 30, ['count' => 30]));

        $this->assertSame(30, User::where('classification', UserClassification::Spam)->count());
        $this->assertSame(UserClassification::Human, $keep->fresh()->classification);
    }

    public function test_bulk_never_touches_staff_and_needs_a_change_and_a_selection(): void
    {
        $customer = $this->customer('a@shop.example');

        // Staff ids smuggled into the selection are ignored.
        $this->asAdmin()->post(route('admin.customers.bulk'), ['scope' => 'selected', 'ids' => [$customer->id, $this->operator->id, $this->admin->id], 'is_active' => '0']);
        $this->assertFalse($customer->fresh()->is_active);
        $this->assertTrue($this->operator->fresh()->is_active);
        $this->assertTrue($this->admin->fresh()->is_active);

        // "All matching" with an empty search still means customers only.
        $this->operator->forceFill(['mfa_enabled' => true])->save();
        $customer->forceFill(['mfa_enabled' => true])->save();
        $this->asAdmin()->post(route('admin.customers.bulk'), ['scope' => 'all', 'mfa_enabled' => '0']);
        $this->assertFalse($customer->fresh()->mfa_enabled);
        $this->assertTrue($this->operator->fresh()->mfa_enabled);

        $this->asAdmin()->post(route('admin.customers.bulk'), ['scope' => 'selected', 'ids' => [$customer->id]])
            ->assertSessionHasErrors('bulk');
        $this->asAdmin()->post(route('admin.customers.bulk'), ['scope' => 'selected', 'classification' => 'spam'])
            ->assertSessionHasErrors('ids');

        $this->actingAs($this->operator)->post(route('admin.customers.bulk'), ['scope' => 'all', 'classification' => 'spam'])->assertForbidden();
    }
}
