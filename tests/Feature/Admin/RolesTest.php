<?php

namespace Tests\Feature\Admin;

use App\Auth\Permissions;
use App\Enums\TicketState;
use App\Enums\UserType;
use App\Models\Role;
use App\Models\TicketStatus;
use App\Models\User;
use App\Support\AdminMenu;
use Illuminate\Support\Facades\Route;

class RolesTest extends AdminTestCase
{
    private function role(string $name, array $permissions): Role
    {
        return Role::create(['name' => $name, 'kind' => 'staff', 'permissions' => $permissions]);
    }

    private function member(Role $role): User
    {
        return User::factory()->operator()->create(['mfa_enabled' => false, 'role_id' => $role->id]);
    }

    public function test_built_in_roles_and_their_permissions(): void
    {
        $this->assertSame(['admin', 'operator', 'customer'], Role::whereNotNull('key')->orderBy('id')->pluck('key')->all());

        // Admins have everything but the audit log, which is opt-in.
        $this->assertSame(array_values(array_diff(Permissions::forKind('staff'), ['audit:read'])), $this->admin->permissions());
        $this->assertTrue($this->operator->hasPermission('ticket:write'));
        $this->assertFalse($this->operator->hasPermission('audit:read'));
        $this->assertFalse($this->operator->hasPermission('queue:all'));
        $this->assertSame(['portal:read', 'portal:reply'], $this->customer->permissions());

        // A customer can never pick up staff permissions, nor an admin account lose any.
        $this->customer->forceFill(['role_id' => Role::system('admin')->id])->save();
        $this->assertSame(['portal:read', 'portal:reply'], $this->customer->fresh()->permissions());
        $this->admin->forceFill(['role_id' => Role::system('operator')->id])->save();
        $this->assertTrue($this->admin->fresh()->hasPermission('database:write'));
    }

    public function test_admins_manage_roles(): void
    {
        $this->asAdmin()->get(route('admin.roles.index'))->assertOk()->assertSee('Agent')->assertSee('Customer');
        $this->asAdmin()->get(route('admin.roles.create'))->assertOk()->assertSee('ticket:write')->assertSee('signature:write')->assertDontSee('portal:read');

        $this->asAdmin()->post(route('admin.roles.store'), ['name' => 'Supervisor', 'permissions' => ['ticket:read', 'audit:read', 'queue:all', 'portal:read', 'made:up']])
            ->assertSessionHasErrors('permissions.3');
        $this->asAdmin()->post(route('admin.roles.store'), ['name' => 'Supervisor', 'permissions' => ['ticket:read', 'audit:read', 'queue:all']])
            ->assertRedirect(route('admin.roles.index'))->assertSessionHasNoErrors();
        $supervisor = Role::where('name', 'Supervisor')->firstOrFail();
        $this->assertSame(['ticket:read', 'queue:all', 'audit:read'], $supervisor->grants());
        $this->asAdmin()->post(route('admin.roles.store'), ['name' => 'Supervisor'])->assertSessionHasErrors('name');

        // The admin role keeps everything whatever is sent; only the audit log can be switched on.
        $admin = Role::system('admin');
        $withoutAudit = array_values(array_diff(Permissions::forKind('staff'), ['audit:read']));
        $this->asAdmin()->get(route('admin.roles.edit', $admin))->assertOk()
            ->assertSee('value="audit:read"  >', false)
            ->assertSee('value="ticket:read" checked disabled', false);
        $this->asAdmin()->put(route('admin.roles.update', $admin), ['name' => 'Administrators', 'permissions' => []])->assertSessionHasNoErrors();
        $this->assertSame('Administrators', $admin->fresh()->name);
        $this->assertSame($withoutAudit, $admin->fresh()->grants());
        $this->asAdmin()->put(route('admin.roles.update', $admin), ['name' => 'Administrators', 'permissions' => ['audit:read']]);
        $this->assertSame(Permissions::forKind('staff'), $admin->fresh()->grants());
        $this->asAdmin()->put(route('admin.roles.update', $admin), ['name' => 'Administrators']);
        $this->assertSame($withoutAudit, $admin->fresh()->grants());

        // Built-in roles and roles in use cannot be deleted.
        $this->asAdmin()->delete(route('admin.roles.destroy', Role::system('operator')))->assertSessionHasErrors('role');
        $this->member($supervisor);
        $this->asAdmin()->delete(route('admin.roles.destroy', $supervisor))->assertSessionHasErrors('role');
        $empty = $this->role('Temp', []);
        $this->asAdmin()->delete(route('admin.roles.destroy', $empty))->assertSessionHasNoErrors();
        $this->assertModelMissing($empty);
    }

    public function test_staff_get_a_role_and_only_admins_hand_out_admin(): void
    {
        $supervisor = $this->role('Supervisor', ['ticket:read', 'queue:all']);
        $form = fn (array $o = []) => $o + [
            'name' => 'Sam', 'email' => 'sam@helpdesk.example', 'role_id' => $supervisor->id,
            'is_active' => '1', 'mfa_enabled' => '1', 'mfa_remember_days' => '7', 'avatar_mode' => 'initials',
        ];

        $this->asAdmin()->post(route('admin.staff.store'), $form())->assertSessionHasNoErrors();
        $sam = User::where('email', 'sam@helpdesk.example')->firstOrFail();
        $this->assertSame(UserType::Operator, $sam->type);
        $this->assertSame($supervisor->id, $sam->role_id);
        $this->assertTrue($sam->canAccessQueue($this->billing->id)); // queue:all without any group

        // Someone with staff:write who is not an admin cannot touch admins or make anyone admin.
        $hr = $this->member($this->role('HR', ['staff:write']));
        $this->actingAs($hr)->get(route('admin.staff.edit', $this->admin))->assertForbidden();
        $this->actingAs($hr)->put(route('admin.staff.update', $sam), $form(['role_id' => Role::system('admin')->id]))->assertSessionHasErrors('role_id');
        $this->actingAs($hr)->put(route('admin.staff.update', $sam), $form(['name' => 'Samuel']))->assertSessionHasNoErrors();
        $this->assertSame('Samuel', $sam->fresh()->name);

        // ...and someone with role:write only grants what they have themselves.
        $roleAdmin = $this->member($this->role('Role keeper', ['role:write', 'ticket:read']));
        $this->actingAs($roleAdmin)->put(route('admin.roles.update', $supervisor), ['name' => 'Supervisor', 'permissions' => ['ticket:read', 'database:write']])
            ->assertSessionHasErrors('permissions');
        $this->actingAs($roleAdmin)->put(route('admin.roles.update', $supervisor), ['name' => 'Supervisor', 'permissions' => ['ticket:read', 'queue:all']])
            ->assertSessionHasNoErrors();
    }

    public function test_each_admin_section_needs_its_permission(): void
    {
        $tagger = $this->member($this->role('Tagger', ['tag:write']));

        $this->actingAs($tagger)->get(route('admin.tags.index'))->assertOk();
        $this->actingAs($tagger)->get(route('admin.index'))->assertOk()
            ->assertSee(route('admin.tags.index'), false)->assertDontSee(route('admin.staff.index'), false);
        $this->actingAs($tagger)->get(route('admin.staff.index'))->assertForbidden();
        $this->actingAs($tagger)->get(route('admin.settings'))->assertForbidden();
        $this->actingAs($tagger)->get(route('admin.backups.index'))->assertForbidden();

        // Without any administration permission there is no administration at all.
        $this->actingAs($this->operator)->get(route('admin.index'))->assertForbidden();
        $this->actingAs($this->operator)->get(route('tickets.index'))->assertDontSee(route('admin.index'), false);

        // Every administration route belongs to a section, so none is left unguarded or unreachable.
        foreach (Route::getRoutes() as $route) {
            if (in_array('admin.section', $route->gatherMiddleware(), true)) {
                $this->assertNotNull(AdminMenu::permissionForRoute($route->getName()), "{$route->getName()} has no permission");
            }
        }
    }

    public function test_ticket_permissions(): void
    {
        $ticket = $this->ticket(['subject' => 'Printer']);
        $reader = $this->member($this->role('Reader', ['ticket:read']));
        $reader->groups()->attach($this->operator->groups()->first());

        $this->actingAs($reader)->get(route('tickets.index'))->assertOk()->assertSee('Printer')
            ->assertDontSee('data-bulk-panel', false)->assertDontSee(route('tickets.export', ['format' => 'csv']), false);
        $this->actingAs($reader)->get(route('tickets.show', $ticket))->assertOk()
            ->assertDontSee('id="composer"', false)->assertDontSee(__('tickets.delete'))
            ->assertDontSee(__('tickets.save_properties'));
        $this->actingAs($reader)->patch(route('tickets.update', $ticket), ['priority' => 1])->assertForbidden();
        $this->actingAs($reader)->delete(route('tickets.destroy', $ticket))->assertForbidden();
        $this->actingAs($reader)->get(route('tickets.export', ['format' => 'csv']))->assertForbidden();
        $this->actingAs($reader)->get(route('tickets.create'))->assertForbidden();

        // ticket:write without ticket:delete cannot reach "deleted" through the properties either.
        Role::system('operator')->update(['permissions' => ['ticket:read', 'ticket:write']]);
        $deleted = TicketStatus::forState(TicketState::Deleted);
        $this->actingAs($this->operator)->patch(route('tickets.update', $ticket), ['status_id' => $deleted->id])->assertSessionHasErrors('status_id');
        $this->assertNotSame(TicketState::Deleted, $ticket->fresh()->state());

        // Nobody without ticket:read sees tickets.
        $nobody = $this->member($this->role('Nobody', []));
        $this->actingAs($nobody)->get(route('tickets.index'))->assertForbidden();
    }

    public function test_customer_role_controls_the_portal(): void
    {
        $this->actingAs($this->customer)->get(route('portal.index'))->assertOk();

        Role::system('customer')->update(['permissions' => []]);
        $this->actingAs($this->customer->fresh())->get(route('portal.index'))->assertForbidden();
    }
}
