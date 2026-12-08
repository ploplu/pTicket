<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;

class AuditTest extends AdminTestCase
{
    public function test_actions_are_recorded(): void
    {
        // Sign-in, failed sign-in (without the password), sign-out.
        $this->admin->forceFill(['password' => 'Correct-Horse-9'])->save();
        $this->post(route('login.store'), ['email' => $this->admin->email, 'password' => 'Correct-Horse-9']);
        $this->post(route('logout'));
        $this->post(route('login.store'), ['email' => $this->admin->email, 'password' => 'wrong']);

        // Administration change, export, deletion.
        $this->asAdmin()->post(route('admin.roles.store'), ['name' => 'Supervisor', 'permissions' => ['audit:read']]);
        $this->asAdmin()->get(route('tickets.export', ['format' => 'csv', 'q' => 'printer']));
        $ticket = $this->ticket(['subject' => 'Spam']);
        $this->asAdmin()->delete(route('tickets.destroy', $ticket));

        $this->assertSame(
            ['auth.login', 'auth.logout', 'auth.failed', 'role.created', 'tickets.exported', 'ticket.deleted'],
            AuditLog::orderBy('id')->pluck('action')->all(),
        );

        $failed = AuditLog::where('action', 'auth.failed')->first();
        $this->assertSame(['email' => $this->admin->email], $failed->context);
        $this->assertStringNotContainsString('wrong', json_encode(AuditLog::all()->toArray()));

        $role = AuditLog::where('action', 'role.created')->first();
        $this->assertSame('Ada Admin', $role->user_name);
        $this->assertSame('Role', $role->subject_type);
        $this->assertSame('Supervisor', $role->subject_label);

        $this->assertSame(['format' => 'csv', 'tickets' => 0, 'filters' => ['q' => 'printer']], AuditLog::where('action', 'tickets.exported')->first()->context);
        $this->assertSame($ticket->number, AuditLog::where('action', 'ticket.deleted')->first()->subject_label);
    }

    public function test_only_audit_readers_see_the_log(): void
    {
        $this->asAdmin()->post(route('admin.roles.store'), ['name' => 'Auditor', 'permissions' => ['audit:read']]);
        $auditor = User::factory()->operator()->create(['mfa_enabled' => false, 'role_id' => Role::where('name', 'Auditor')->value('id')]);

        $this->actingAs($this->operator)->get(route('admin.audit.index'))->assertForbidden();
        $this->actingAs($this->operator)->get(route('home'))->assertDontSee(route('admin.audit.index'), false);
        // Not even admins, unless the Admin role is given the audit log.
        $this->asAdmin()->get(route('admin.audit.index'))->assertForbidden();
        $this->asAdmin()->get(route('admin.index'))->assertDontSee(route('admin.audit.index'), false);

        // It lives in the administration: an auditor gets the Administration link, with only the audit log in it.
        $this->actingAs($auditor)->get(route('home'))->assertSee(route('admin.index'), false)->assertDontSee(route('admin.audit.index'), false);
        $this->actingAs($auditor)->get(route('admin.index'))->assertOk()->assertSee(route('admin.audit.index'), false)->assertDontSee(route('admin.staff.index'), false);
        $this->actingAs($auditor)->get(route('admin.staff.index'))->assertForbidden();
        $this->actingAs($auditor)->get('/audit')->assertRedirect('/admin/audit');
        $this->actingAs($auditor)->get(route('admin.audit.index'))->assertOk()
            ->assertSee('role.created')->assertSee('Auditor')->assertSee('Ada Admin');

        // Filters: area, search, dates.
        $this->actingAs($auditor)->get(route('admin.audit.index', ['area' => 'auth']))->assertOk()->assertDontSee('role.created');
        $this->actingAs($auditor)->get(route('admin.audit.index', ['q' => 'Auditor']))->assertSee('role.created');
        $this->actingAs($auditor)->get(route('admin.audit.index', ['from' => now()->addDays(2)->format('Y-m-d')]))->assertSee(__('audit.none'));
        $this->actingAs($auditor)->get(route('admin.audit.index', ['area' => 'x" onmouseover']))->assertSessionHasErrors('area');
    }
}
