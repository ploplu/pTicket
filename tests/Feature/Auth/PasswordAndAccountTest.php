<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\InstalledApp;
use Tests\TestCase;

class PasswordAndAccountTest extends TestCase
{
    use InstalledApp;

    public function test_reset_link_does_not_reveal_unknown_addresses(): void
    {
        Notification::fake();

        $this->post(route('password.email'), ['email' => 'nobody@example.com'])
            ->assertSessionHas('status', __('account.reset_link_sent'));

        Notification::assertNothingSent();
    }

    public function test_password_reset_flow(): void
    {
        Notification::fake();
        $user = User::factory()->operator()->create();
        $user->trustedDevices()->create(['token_hash' => str_repeat('a', 64), 'expires_at' => now()->addDay()]);

        $this->post(route('password.email'), ['email' => $user->email]);

        $token = null;
        Notification::assertSentTo($user, ResetPassword::class, function ($notification) use (&$token) {
            $token = $notification->token;

            return true;
        });

        $this->get(route('password.reset', ['token' => $token, 'email' => $user->email]))->assertOk();

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'NewSecret12345',
            'password_confirmation' => 'NewSecret12345',
        ])->assertRedirect(route('login'));

        $this->assertGuest();
        $this->assertTrue(Hash::check('NewSecret12345', $user->fresh()->password));
        $this->assertSame(0, $user->trustedDevices()->count());
    }

    public function test_change_password(): void
    {
        $user = User::factory()->operator()->create();

        $this->actingAs($user)->put(route('account.security.password'), [
            'current_password' => 'wrong',
            'password' => 'NewSecret12345',
            'password_confirmation' => 'NewSecret12345',
        ])->assertSessionHasErrorsIn('password', 'current_password');

        $this->put(route('account.security.password'), [
            'current_password' => 'password',
            'password' => 'NewSecret12345',
            'password_confirmation' => 'NewSecret12345',
        ])->assertSessionHas('status');

        $this->assertTrue(Hash::check('NewSecret12345', $user->fresh()->password));
    }

    public function test_reset_mfa_signs_out_and_requires_enrolment(): void
    {
        $user = User::factory()->operator()->create();
        $user->forceFill(['mfa_method' => 'totp', 'totp_secret' => 'JBSWY3DPEHPK3PXP'])->save();

        $this->actingAs($user)->get(route('account.security'))->assertOk()->assertSee(__('account.mfa_method_totp'));

        $this->delete(route('account.security.mfa'), ['current_password' => 'password'])
            ->assertRedirect(route('login'));

        $this->assertGuest();
        $this->assertNull($user->fresh()->mfa_method);
        $this->assertNull($user->fresh()->totp_secret);
    }
}
