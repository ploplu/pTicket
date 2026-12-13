<?php

namespace Tests\Feature\Auth;

use App\Auth\Microsoft\MicrosoftSettings;
use App\Models\User;
use App\Portal\MagicLinks;
use App\Support\LocalLogin;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Tickets\TicketTestCase;

class LocalLoginTest extends TicketTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->customer->forceFill(['password' => Hash::make('password'), 'mfa_enabled' => false])->save();
        $this->operator->forceFill(['mfa_enabled' => false])->save();
    }

    private function microsoft(bool $enabled = true): void
    {
        app(MicrosoftSettings::class)->save(['enabled' => $enabled, 'tenant_id' => '11111111-2222-3333-4444-555555555555', 'client_id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', 'client_secret' => 'shh']);
    }

    private function switches(bool $staff, bool $customers): void
    {
        app(LocalLogin::class)->save(['staff' => $staff, 'customers' => $customers]);
    }

    private function signIn(User $user)
    {
        return $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);
    }

    public function test_staff_switched_off_refuses_staff_passwords_admins_too_but_not_customers(): void
    {
        $this->microsoft();
        $this->switches(staff: false, customers: true);
        $admin = User::factory()->admin()->create(['mfa_enabled' => false]);

        foreach ([$this->operator, $admin] as $user) {
            $this->signIn($user)->assertSessionHasErrors(['email' => __('account.local_login_disabled')]);
            $this->assertGuest();
        }

        $this->signIn($this->customer)->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($this->customer);
    }

    public function test_the_add_on_refuses_staff_passwords_too(): void
    {
        $this->microsoft();
        $this->switches(staff: false, customers: true);

        $this->postJson(route('api.addon.login'), ['email' => $this->operator->email, 'password' => 'password'])
            ->assertUnprocessable()->assertJsonValidationErrors(['email' => __('account.local_login_disabled')]);
    }

    public function test_a_wrong_password_still_gets_the_usual_error(): void
    {
        $this->microsoft();
        $this->switches(staff: false, customers: true);

        $this->post(route('login.store'), ['email' => $this->operator->email, 'password' => 'wrong'])
            ->assertSessionHasErrors(['email' => __('auth.failed')]);
    }

    public function test_customers_switched_off(): void
    {
        $this->switches(staff: true, customers: false);
        Notification::fake();

        $this->signIn($this->customer)->assertSessionHasErrors(['email' => __('account.local_login_disabled')]);
        $this->signIn($this->operator)->assertRedirect(route('home'));
        auth()->logout();

        // No reset link, with the same answer as always.
        $this->post(route('password.email'), ['email' => $this->customer->email])->assertSessionHas('status', __('account.reset_link_sent'));
        Notification::assertNothingSent();

        // The portal no longer offers a login.
        $ticket = $this->ticket();
        $this->customer->forceFill(['password' => null])->save();
        $this->get(app(MagicLinks::class)->create($ticket, $ticket->customer));
        $this->get(route('portal.show', $ticket))->assertOk()->assertDontSee(__('portal.create_login_title'));
        $this->post(route('portal.login', $ticket))->assertForbidden();
    }

    public function test_staff_passwords_keep_working_while_there_is_no_other_way_in(): void
    {
        $this->microsoft();
        $this->switches(staff: false, customers: true);
        $this->microsoft(false);

        $this->signIn($this->operator)->assertRedirect(route('home'));
    }

    public function test_the_login_page_shows_only_microsoft_when_no_password_can_be_used(): void
    {
        $this->get(route('login'))->assertSee('name="password"', false);

        $this->microsoft();
        $this->switches(staff: false, customers: true);
        $this->get(route('login'))->assertSee('name="password"', false)->assertSee(__('account.microsoft_sign_in'));

        $this->switches(staff: false, customers: false);
        $this->get(route('login'))->assertDontSee('name="password"', false)->assertSee(__('account.microsoft_sign_in'));
    }

    public function test_the_admin_page(): void
    {
        $admin = User::factory()->admin()->create(['mfa_enabled' => false]);

        $this->actingAs($this->operator)->get(route('admin.sign-in.edit'))->assertForbidden();

        $this->actingAs($admin)->get(route('admin.sign-in.edit'))->assertOk()->assertSee(__('admin.sign_in.staff'));
        $this->get(route('admin.index'))->assertSee(route('admin.sign-in.edit'), false)
            ->assertDontSee(route('admin.microsoft.edit'), false)->assertDontSee(route('admin.directory.edit'), false);

        // One menu entry; the three pages are tabs of it and keep it highlighted.
        foreach (['admin.sign-in.edit', 'admin.microsoft.edit', 'admin.directory.edit'] as $page) {
            $this->get(route($page))->assertOk()
                ->assertSee(__('admin.sign_in.tabs.password'))->assertSee(__('admin.sign_in.tabs.microsoft'))->assertSee(__('admin.sign_in.tabs.directory'))
                ->assertSee('class="nav-item active" href="'.route('admin.sign-in.edit').'"', false)
                ->assertSee('href="'.route($page).'" class="active" aria-current="page"', false);
        }

        // Not without another way in for staff.
        $this->put(route('admin.sign-in.update'), ['customers' => '1'])
            ->assertSessionHasErrors(['staff' => __('admin.sign_in.needs_other_method')]);
        $this->assertTrue(app(LocalLogin::class)->all()['staff']);

        $this->microsoft();
        $this->put(route('admin.sign-in.update'), ['customers' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(['staff' => false, 'customers' => true], app(LocalLogin::class)->all());

        // Microsoft switched off later: the page says passwords still work.
        $this->microsoft(false);
        $this->get(route('admin.sign-in.edit'))->assertSee(__('admin.sign_in.fail_open'));
    }
}
