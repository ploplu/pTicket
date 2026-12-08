<?php

namespace Tests\Feature\Api;

use App\Models\ApiKey;
use App\Models\AuditLog;
use App\Models\User;
use App\Notifications\MfaCodeNotification;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;
use Tests\Feature\Tickets\TicketTestCase;

class AddonAuthTest extends TicketTestCase
{
    private function login(array $data): TestResponse
    {
        return $this->postJson(route('api.addon.login'), $data + ['password' => 'password', 'device' => 'Windows']);
    }

    public function test_an_agent_without_two_step_verification_gets_a_key(): void
    {
        $res = $this->login(['email' => $this->operator->email])->assertCreated()
            ->assertJsonPath('status', 'signed_in')
            ->assertJsonPath('user.name', 'Olivia Operator');

        $key = ApiKey::sole();
        $this->assertSame('Thunderbird (Windows)', $key->name);
        $this->assertSame(ApiKey::CLIENT_THUNDERBIRD, $key->client);
        $this->assertSame(ApiKey::SCOPES, $key->scopes);
        $this->assertTrue($key->user->is($this->operator));
        $this->assertTrue(AuditLog::where('action', 'auth.addon_login')->exists());

        // The key works, and signing out revokes it.
        $plain = $res->json('key');
        $this->withHeader('X-Api-Key', $plain)->getJson(route('api.me'))->assertOk()->assertJsonPath('data.user.id', $this->operator->id);
        $this->withHeader('X-Api-Key', $plain)->postJson(route('api.addon.logout'))->assertNoContent();
        $this->assertNotNull($key->fresh()->revoked_at);
        $this->flushHeaders();
        $this->withHeader('X-Api-Key', $plain)->getJson(route('api.me'))->assertUnauthorized();
    }

    public function test_wrong_passwords_and_customers_are_refused(): void
    {
        $this->login(['email' => $this->operator->email, 'password' => 'nope'])->assertUnprocessable()->assertJsonValidationErrors('email');

        $customer = User::factory()->create(['mfa_enabled' => false]);
        $this->login(['email' => $customer->email])->assertUnprocessable()
            ->assertJsonPath('errors.email.0', __('account.addon_staff_only'));

        $this->operator->update(['is_active' => false]);
        $this->login(['email' => $this->operator->email])->assertUnprocessable();

        $this->assertSame(0, ApiKey::count());
    }

    public function test_the_authenticator_code_is_asked_before_the_key(): void
    {
        $google2fa = new Google2FA;
        $secret = $google2fa->generateSecretKey(32);
        $this->operator->forceFill(['mfa_enabled' => true, 'mfa_method' => 'totp', 'totp_secret' => $secret])->save();

        $token = $this->login(['email' => $this->operator->email])->assertOk()
            ->assertJsonPath('status', 'mfa')->assertJsonPath('method', 'totp')
            ->assertJsonMissingPath('key')->json('token');
        $this->assertSame(0, ApiKey::count());

        $this->postJson(route('api.addon.mfa'), ['token' => $token, 'code' => '000000'])->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->postJson(route('api.addon.mfa'), ['token' => 'forged', 'code' => $google2fa->getCurrentOtp($secret)])->assertJsonValidationErrors('token');

        $this->postJson(route('api.addon.mfa'), ['token' => $token, 'code' => $google2fa->getCurrentOtp($secret)])->assertCreated()
            ->assertJsonPath('status', 'signed_in');
        $this->assertSame(1, ApiKey::count());

        // The pending sign-in is used up.
        $this->postJson(route('api.addon.mfa'), ['token' => $token, 'code' => $google2fa->getCurrentOtp($secret)])->assertJsonValidationErrors('token');
    }

    public function test_the_code_can_come_by_email(): void
    {
        Notification::fake();
        $this->operator->forceFill(['mfa_enabled' => true, 'mfa_method' => 'email'])->save();

        $token = $this->login(['email' => $this->operator->email])->assertJsonPath('method', 'email')->json('token');
        $code = null;
        Notification::assertSentTo($this->operator, MfaCodeNotification::class, function ($n) use (&$code) {
            $code = $n->code;

            return true;
        });

        $this->postJson(route('api.addon.mfa.resend'), ['token' => $token])->assertOk();
        Notification::assertSentToTimes($this->operator, MfaCodeNotification::class, 2);
        Notification::assertSentTo($this->operator, MfaCodeNotification::class, function ($n) use (&$code) {
            $code = $n->code;

            return true;
        });

        $this->postJson(route('api.addon.mfa'), ['token' => $token, 'code' => $code])->assertCreated();
    }

    public function test_accounts_still_enrolling_are_sent_to_the_website(): void
    {
        $this->operator->forceFill(['mfa_enabled' => true, 'mfa_method' => null])->save();

        $this->login(['email' => $this->operator->email])->assertUnprocessable()
            ->assertJsonPath('errors.email.0', __('account.addon_mfa_setup'));
    }

    public function test_agents_see_and_end_their_add_on_sign_ins(): void
    {
        [$mine] = ApiKey::generate($this->operator, 'Thunderbird (Windows)', ApiKey::SCOPES, client: ApiKey::CLIENT_THUNDERBIRD);
        [$adminMade] = ApiKey::generate($this->operator, 'Webshop', ApiKey::SCOPES);
        $other = User::factory()->operator()->create(['mfa_enabled' => false]);
        [$foreign] = ApiKey::generate($other, 'Thunderbird (macOS)', ApiKey::SCOPES, client: ApiKey::CLIENT_THUNDERBIRD);

        $this->actingAs($this->operator)->get(route('account.security'))->assertOk()
            ->assertSee(__('account.addon'))
            ->assertSee('Thunderbird (Windows)')
            ->assertDontSee('Thunderbird (macOS)')
            ->assertDontSee('Webshop')
            ->assertSee(route('thunderbird.download'), false);

        $this->delete(route('account.security.addon', $foreign))->assertNotFound();
        $this->delete(route('account.security.addon', $adminMade))->assertNotFound();
        $this->delete(route('account.security.addon', $mine))->assertRedirect();
        $this->assertNotNull($mine->fresh()->revoked_at);
        $this->assertNull($foreign->fresh()->revoked_at);
        $this->assertNull($adminMade->fresh()->revoked_at);
    }

    public function test_a_new_password_signs_the_add_on_out(): void
    {
        [$addon] = ApiKey::generate($this->operator, 'Thunderbird', ApiKey::SCOPES, client: ApiKey::CLIENT_THUNDERBIRD);
        [$adminMade] = ApiKey::generate($this->operator, 'Webshop', ApiKey::SCOPES);

        $this->actingAs($this->operator)->put(route('account.security.password'), [
            'current_password' => 'password', 'password' => 'NewPassword123x', 'password_confirmation' => 'NewPassword123x',
        ])->assertSessionHas('status', __('account.password_updated_addons'));

        $this->assertNotNull($addon->fresh()->revoked_at);
        $this->assertNull($adminMade->fresh()->revoked_at);
    }

    public function test_logging_out_leaves_keys_made_by_an_admin_alone(): void
    {
        [$key, $plain] = ApiKey::generate($this->operator, 'Webshop', ApiKey::SCOPES);

        $this->withHeader('X-Api-Key', $plain)->postJson(route('api.addon.logout'))->assertNoContent();
        $this->assertNull($key->fresh()->revoked_at);
    }

    public function test_customers_do_not_see_the_add_on(): void
    {
        $customer = User::factory()->create(['mfa_enabled' => false]);

        $this->actingAs($customer)->get(route('account.security'))->assertOk()->assertDontSee(__('account.addon'));
    }
}
