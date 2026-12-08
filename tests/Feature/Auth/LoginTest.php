<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Support\Settings;
use Tests\Concerns\InstalledApp;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use InstalledApp;

    private function user(array $attributes = [], string $state = 'operator'): User
    {
        return User::factory()->{$state}()->create($attributes + ['mfa_enabled' => false]);
    }

    public function test_guests_are_sent_to_login(): void
    {
        $this->get('/')->assertOk()->assertViewIs('landing')->assertSee(route('login'), false);
        $this->get(route('tickets.index'))->assertRedirect(route('login'));
        $this->get(route('login'))->assertOk()->assertSee(__('account.sign_in'));
    }

    public function test_user_without_mfa_signs_in(): void
    {
        $user = $this->user();

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('home'));

        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->last_login_at);
    }

    public function test_wrong_password_is_rejected_and_throttled(): void
    {
        $user = $this->user();

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('login.store'), ['email' => $user->email, 'password' => 'nope'])
                ->assertSessionHasErrors(['email' => __('auth.failed')]);
        }

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_unknown_email_gives_the_same_error(): void
    {
        $this->post(route('login.store'), ['email' => 'nobody@example.com', 'password' => 'x'])
            ->assertSessionHasErrors(['email' => __('auth.failed')]);
    }

    public function test_customer_without_password_cannot_sign_in(): void
    {
        $customer = User::factory()->create(['password' => null]);

        $this->post(route('login.store'), ['email' => $customer->email, 'password' => ''])
            ->assertSessionHasErrors('password');
        $this->assertGuest();
    }

    public function test_disabled_user_is_rejected(): void
    {
        $user = $this->user(['is_active' => false]);

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors(['email' => __('account.disabled')]);
        $this->assertGuest();
    }

    public function test_maintenance_mode_only_lets_admins_in(): void
    {
        app(Settings::class)->set('maintenance_mode', true);
        $operator = $this->user();
        $admin = $this->user([], 'admin');

        $this->post(route('login.store'), ['email' => $operator->email, 'password' => 'password'])
            ->assertSessionHasErrors(['email' => __('account.maintenance')]);
        $this->assertGuest();

        $this->post(route('login.store'), ['email' => $admin->email, 'password' => 'password'])
            ->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($admin);
    }

    public function test_maintenance_mode_signs_out_active_operators(): void
    {
        $operator = $this->user();
        $this->actingAs($operator)->get('/')->assertOk();

        app(Settings::class)->set('maintenance_mode', true);

        $this->get('/')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_mfa_user_must_enrol_before_being_signed_in(): void
    {
        $user = $this->user(['mfa_enabled' => true]);

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('mfa.setup'));

        $this->assertGuest();
        $this->get(route('tickets.index'))->assertRedirect(route('login'));
    }

    public function test_logout(): void
    {
        $this->actingAs($this->user())->post(route('logout'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_customers_land_on_the_portal(): void
    {
        $customer = User::factory()->create(['mfa_enabled' => false]);

        $this->actingAs($customer)->get('/')->assertRedirect(route('portal.index'));
        $this->get(route('portal.index'))->assertOk()->assertViewIs('portal.index');
    }
}
