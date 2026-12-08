<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Notifications\MfaCodeNotification;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;
use Tests\Concerns\InstalledApp;
use Tests\TestCase;

class MfaTest extends TestCase
{
    use InstalledApp;

    private Google2FA $google2fa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->google2fa = new Google2FA;
    }

    private function totpUser(array $attributes = []): User
    {
        $user = User::factory()->operator()->create($attributes);
        $user->forceFill(['mfa_method' => 'totp', 'totp_secret' => $this->google2fa->generateSecretKey(32)])->save();

        return $user;
    }

    private function login(User $user): TestResponse
    {
        return $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);
    }

    public function test_totp_enrolment(): void
    {
        $user = User::factory()->operator()->create();

        $this->login($user)->assertRedirect(route('mfa.setup'));
        $this->get(route('mfa.setup'))->assertOk()->assertSee('<svg', false);

        $secret = session('mfa.setup_secret');

        $this->post(route('mfa.setup.totp'), ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertGuest();

        $response = $this->post(route('mfa.setup.totp'), ['code' => $this->google2fa->getCurrentOtp($secret)]);

        $response->assertRedirect(route('home'));
        $response->assertCookie(config('ticket.mfa.trust_cookie'));
        $this->assertAuthenticatedAs($user);
        $this->assertSame('totp', $user->fresh()->mfa_method);
        $this->assertSame($secret, $user->fresh()->totp_secret);
    }

    public function test_email_enrolment(): void
    {
        Notification::fake();
        $user = User::factory()->operator()->create();

        $this->login($user);
        $this->post(route('mfa.setup.email.send'))->assertRedirect(route('mfa.setup'));

        $code = null;
        Notification::assertSentTo($user, MfaCodeNotification::class, function ($notification) use (&$code) {
            $code = $notification->code;

            return true;
        });

        $this->post(route('mfa.setup.email'), ['code' => $code])->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($user);
        $this->assertSame('email', $user->fresh()->mfa_method);
    }

    public function test_totp_challenge_and_replay_protection(): void
    {
        $user = $this->totpUser(['mfa_remember_days' => 0]);
        $code = $this->google2fa->getCurrentOtp($user->totp_secret);

        $this->login($user)->assertRedirect(route('mfa.challenge'));
        $this->get(route('mfa.challenge'))->assertOk();

        $this->post(route('mfa.verify'), ['code' => '111111'])->assertSessionHasErrors('code');
        $this->post(route('mfa.verify'), ['code' => $code])->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($user);

        $this->post(route('logout'));
        $this->login($user);
        $this->post(route('mfa.verify'), ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_email_challenge(): void
    {
        Notification::fake();
        $user = User::factory()->operator()->create();
        $user->forceFill(['mfa_method' => 'email'])->save();

        $this->login($user)->assertRedirect(route('mfa.challenge'));
        $this->get(route('mfa.challenge'))->assertOk();

        $code = null;
        Notification::assertSentTo($user, MfaCodeNotification::class, function ($notification) use (&$code) {
            $code = $notification->code;

            return true;
        });

        $this->post(route('mfa.verify'), ['code' => $code])->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_wrong_codes_are_throttled(): void
    {
        $user = $this->totpUser();
        $this->login($user);

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('mfa.verify'), ['code' => '000000']);
        }

        $this->post(route('mfa.verify'), ['code' => $this->google2fa->getCurrentOtp($user->totp_secret)])
            ->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_trusted_browser_skips_mfa_and_stays_signed_in_for_a_week(): void
    {
        $user = $this->totpUser();

        $this->login($user);
        $response = $this->post(route('mfa.verify'), ['code' => $this->google2fa->getCurrentOtp($user->totp_secret)]);

        $trust = $response->getCookie(config('ticket.mfa.trust_cookie'));
        $this->assertEqualsWithDelta(now()->addDays(7)->timestamp, $trust->getExpiresTime(), 120);

        $recaller = collect($response->headers->getCookies())->first(fn ($cookie) => str_starts_with($cookie->getName(), 'remember_web_'));
        $this->assertNotNull($recaller);
        $this->assertEqualsWithDelta(now()->addDays(7)->timestamp, $recaller->getExpiresTime(), 120);

        $this->post(route('logout'));
        $this->assertGuest();

        $this->withCookie(config('ticket.mfa.trust_cookie'), $trust->getValue())
            ->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_trust_cookie_of_another_user_is_ignored(): void
    {
        $alice = $this->totpUser();
        $bob = $this->totpUser();

        $this->login($alice);
        $trust = $this->post(route('mfa.verify'), ['code' => $this->google2fa->getCurrentOtp($alice->totp_secret)])
            ->getCookie(config('ticket.mfa.trust_cookie'));
        $this->post(route('logout'));

        $this->withCookie(config('ticket.mfa.trust_cookie'), $trust->getValue())
            ->post(route('login.store'), ['email' => $bob->email, 'password' => 'password'])
            ->assertRedirect(route('mfa.challenge'));
        $this->assertGuest();
    }

    public function test_remember_days_zero_never_trusts_the_browser(): void
    {
        $user = $this->totpUser(['mfa_remember_days' => 0]);

        $this->login($user);
        $this->post(route('mfa.verify'), ['code' => $this->google2fa->getCurrentOtp($user->totp_secret)])
            ->assertCookieMissing(config('ticket.mfa.trust_cookie'));

        $this->assertSame(0, $user->trustedDevices()->count());
    }

    public function test_challenge_requires_a_pending_login(): void
    {
        $this->get(route('mfa.challenge'))->assertRedirect(route('login'));
        $this->post(route('mfa.verify'), ['code' => '123456'])->assertRedirect(route('login'));
    }

    public function test_pending_login_expires(): void
    {
        $user = $this->totpUser();
        $this->login($user);

        $this->travel(11)->minutes();

        $this->post(route('mfa.verify'), ['code' => $this->google2fa->getCurrentOtp($user->totp_secret)])
            ->assertRedirect(route('login'));
        $this->assertGuest();
    }
}
