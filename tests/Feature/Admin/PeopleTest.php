<?php

namespace Tests\Feature\Admin;

use App\Enums\UserClassification;
use App\Enums\UserType;
use App\Models\Group;
use App\Models\Role;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;

class PeopleTest extends AdminTestCase
{
    /** @return array<string, mixed> */
    private function staffForm(array $overrides = []): array
    {
        $data = $overrides + [
            'name' => 'Otto Operator', 'email' => 'otto@helpdesk.example', 'type' => 'operator',
            'is_active' => '1', 'mfa_enabled' => '1', 'mfa_remember_days' => '7', 'avatar_mode' => 'initials',
            'groups' => [(string) Group::where('name', 'Support')->value('id')],
        ];

        // The form picks a role; "type" names the built-in one.
        $data['role_id'] ??= (string) Role::system($data['type'])?->id;
        unset($data['type']);

        return $data;
    }

    public function test_create_operator_with_password_link(): void
    {
        Notification::fake();

        $this->asAdmin()->post(route('admin.staff.store'), $this->staffForm(['send_link' => '1']))->assertSessionHasNoErrors();

        $otto = User::where('email', 'otto@helpdesk.example')->firstOrFail();
        $this->assertSame(UserType::Operator, $otto->type);
        $this->assertNull($otto->password);
        $this->assertTrue($otto->canAccessQueue($this->general->id));
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $otto->avatarUrl());
        Notification::assertSentTo($otto, ResetPassword::class);
    }

    public function test_staff_list_has_one_paginated_tab_per_role(): void
    {
        // Admin tab: Ada (from setUp) + 2; operator tab: Olivia (from setUp) + 30 → 2 pages.
        User::factory()->admin()->count(2)->create();
        User::factory()->operator()->count(30)->sequence(fn ($s) => ['name' => sprintf('Op %02d', $s->index)])->create();

        $admins = $this->asAdmin()->get(route('admin.staff.index'))->assertOk();
        $admins->assertSee(__('admin.nav.staff'))
            ->assertSee(__('admin.staff.tabs.admin').' <span class="muted">(3)</span>', false)
            ->assertSee(__('admin.staff.tabs.operator').' <span class="muted">(31)</span>', false)
            ->assertSee($this->admin->email)->assertDontSee($this->operator->email)
            ->assertSee(route('admin.staff.create', ['role' => 'admin']), false);

        $page1 = $this->asAdmin()->get(route('admin.staff.index', ['role' => 'operator']))->assertOk();
        $page1->assertSee('Op 00')->assertDontSee($this->admin->email)->assertSee('role=operator&amp;page=2', false);
        $this->assertCount(\App\Http\Controllers\Admin\StaffController::PER_PAGE, $page1->viewData('users'));

        $page2 = $this->asAdmin()->get(route('admin.staff.index', ['role' => 'operator', 'page' => 2]));
        $page2->assertSee('Op 29')->assertDontSee('Op 00');

        // An unknown role falls back to the admin tab.
        $this->asAdmin()->get(route('admin.staff.index', ['role' => 'customer']))->assertSee($this->admin->email)->assertDontSee('Op 00');

        // "Add" on a tab preselects that role, and saving returns to the person's tab.
        $this->asAdmin()->get(route('admin.staff.create', ['role' => 'admin']))->assertSee('<option value="'.Role::system('admin')->id.'" selected>', false);
        $this->asAdmin()->get(route('admin.staff.create'))->assertSee('<option value="'.Role::system('operator')->id.'" selected>', false);
        $this->asAdmin()->post(route('admin.staff.store'), $this->staffForm())->assertRedirect(route('admin.staff.index', ['role' => 'operator']));
    }

    public function test_staff_team_and_phone(): void
    {
        $this->asAdmin()->post(route('admin.staff.store'), $this->staffForm(['team' => ' IT Support ', 'phone' => '+352 (0) 12-34/56']))->assertSessionHasNoErrors();

        $otto = User::where('email', 'otto@helpdesk.example')->firstOrFail();
        $this->assertSame('IT Support', $otto->team);
        $this->assertSame('+352 (0) 12-34/56', $otto->phone);
        $this->asAdmin()->get(route('admin.staff.index', ['role' => 'operator']))->assertSee('IT Support')->assertSee('+352 (0) 12-34/56');
        $this->asAdmin()->get(route('admin.signatures.create'))->assertSee('agent.team')->assertSee('agent.phone');

        // Both are optional and cleared when emptied; phone numbers hold no letters.
        $this->asAdmin()->put(route('admin.staff.update', $otto), $this->staffForm(['team' => '', 'phone' => '']))->assertSessionHasNoErrors();
        $this->assertNull($otto->fresh()->team);
        $this->assertNull($otto->fresh()->phone);
        $this->asAdmin()->put(route('admin.staff.update', $otto), $this->staffForm(['phone' => 'call me']))->assertSessionHasErrors('phone');
    }

    public function test_staff_edit_their_own_team_and_phone_in_the_profile(): void
    {
        $this->asAdmin()->get(route('account.security'))->assertSee(route('account.profile'), false);
        $this->asAdmin()->get(route('account.profile'))->assertOk()->assertSee('name="team"', false)->assertSee('name="phone"', false);

        $this->asAdmin()->put(route('account.profile.update'), ['name' => 'Ada L.', 'team' => 'Service Desk', 'phone' => '+352 621 000 000'])
            ->assertRedirect(route('account.profile'))->assertSessionHasNoErrors();
        $this->assertSame('Ada L.', $this->admin->fresh()->name);
        $this->assertSame('Service Desk', $this->admin->fresh()->team);
        $this->assertSame('+352 621 000 000', $this->admin->fresh()->phone);

        $this->asAdmin()->put(route('account.profile.update'), ['name' => 'x', 'team' => 'x', 'phone' => 'ring ring'])->assertSessionHasErrors('phone');
        $this->asAdmin()->put(route('account.profile.update'), ['name' => '', 'team' => 'x'])->assertSessionHasErrors('name');
        $this->assertSame('Service Desk', $this->admin->fresh()->team);
        $this->assertSame('Ada L.', $this->admin->fresh()->name);

        // Customers have no profile tab.
        $this->flushSession();
        $this->customer->forceFill(['password' => 'CorrectHorse42', 'mfa_enabled' => false])->save();
        $this->actingAs($this->customer)->get(route('account.security'))->assertOk()->assertDontSee(route('account.profile'), false);
        $this->actingAs($this->customer)->put(route('account.profile.update'), ['team' => 'Hackers'])->assertForbidden();
        $this->assertNull($this->customer->fresh()->team);
    }

    public function test_staff_validation(): void
    {
        $this->asAdmin()->post(route('admin.staff.store'), $this->staffForm(['email' => $this->customer->email]))->assertSessionHasErrors('email');
        $this->asAdmin()->post(route('admin.staff.store'), $this->staffForm(['type' => 'customer']))->assertSessionHasErrors('role_id');
        $this->asAdmin()->post(route('admin.staff.store'), $this->staffForm(['password' => 'short', 'password_confirmation' => 'short']))->assertSessionHasErrors('password');
    }

    public function test_admins_cannot_lock_themselves_or_everyone_out(): void
    {
        $self = fn (array $o) => $this->asAdmin()->put(route('admin.staff.update', $this->admin), $this->staffForm($o + ['name' => 'Ada', 'email' => $this->admin->email, 'type' => 'admin']));

        $self(['type' => 'operator'])->assertSessionHasErrors('role_id');
        $self(['is_active' => '0'])->assertSessionHasErrors('role_id');

        // Another admin may demote Ada while she is not the last admin...
        $other = User::factory()->admin()->create();
        $this->actingAs($other)->put(route('admin.staff.update', $this->admin), $this->staffForm(['name' => 'Ada', 'email' => $this->admin->email, 'type' => 'operator']))
            ->assertSessionHasNoErrors();
        $this->assertSame(UserType::Operator, $this->admin->fresh()->type);

        // ...and the remaining admin cannot demote themselves, so one active admin always remains.
        $this->actingAs($other)->put(route('admin.staff.update', $other), $this->staffForm(['name' => 'X', 'email' => $other->email, 'type' => 'operator']))
            ->assertSessionHasErrors('role_id');
        $this->assertSame(UserType::Admin, $other->fresh()->type);
    }

    public function test_password_change_deactivation_and_mfa_reset(): void
    {
        $this->operator->forceFill(['mfa_method' => 'totp', 'totp_secret' => 'SECRET'])->save();
        $this->operator->trustedDevices()->create(['token_hash' => str_repeat('a', 64), 'expires_at' => now()->addDay()]);

        $this->asAdmin()->post(route('admin.staff.reset-mfa', $this->operator))->assertSessionHasNoErrors();
        $fresh = $this->operator->fresh();
        $this->assertNull($fresh->mfa_method);
        $this->assertNull($fresh->totp_secret);
        $this->assertSame(0, $fresh->trustedDevices()->count());

        $this->asAdmin()->put(route('admin.staff.update', $this->operator), $this->staffForm([
            'name' => 'Olivia', 'email' => $this->operator->email, 'is_active' => '0',
            'password' => 'NewPassword123', 'password_confirmation' => 'NewPassword123',
        ]))->assertSessionHasNoErrors();

        $fresh = $this->operator->fresh();
        $this->assertFalse($fresh->is_active);
        $this->assertTrue(password_verify('NewPassword123', $fresh->password));
    }

    public function test_customers_list_and_classification(): void
    {
        User::factory()->create(['email' => 'news@shop.example', 'classification' => UserClassification::Newsletter]);

        $this->asAdmin()->get(route('admin.customers.index', ['classification' => 'newsletter']))
            ->assertSee('news@shop.example')->assertDontSee('carl@customer.example');
        $this->asAdmin()->get(route('admin.customers.index', ['q' => 'carl']))->assertSee('carl@customer.example');

        $this->asAdmin()->patch(route('admin.customers.classify', $this->customer), ['classification' => 'spam'])->assertSessionHasNoErrors();
        $this->assertSame(UserClassification::Spam, $this->customer->fresh()->classification);

        $this->asAdmin()->put(route('admin.customers.update', $this->customer), [
            'name' => 'Carl C.', 'email' => 'carl@customer.example', 'classification' => 'human', 'is_active' => '0', 'mfa_enabled' => '0',
        ])->assertSessionHasNoErrors();
        $this->assertFalse($this->customer->fresh()->is_active);

        $this->asAdmin()->patch(route('admin.customers.classify', $this->operator), ['classification' => 'spam'])->assertNotFound();
    }
}
