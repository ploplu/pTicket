<?php

namespace Tests\Feature\Auth;

use App\Support\Captcha\ProofOfWork;
use App\Support\Settings;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Hash;
use Tests\Feature\Tickets\TicketTestCase;

class CaptchaTest extends TicketTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        RateLimiter::clear('webform-ip:127.0.0.1');
        app(Settings::class)->set('captcha_forms', ProofOfWork::FORMS);
        app(Settings::class)->set('captcha_level', 'low');
        $this->operator->forceFill(['password' => Hash::make('Correct-Horse-9')])->save();
    }

    /** What the browser's worker does: try numbers until the hash matches. */
    private function solve(?array $challenge = null, ?int $number = null): string
    {
        $challenge ??= $this->getJson(route('captcha'))->assertOk()->json();

        if ($number === null) {
            for ($n = 0; $n <= $challenge['maxnumber']; $n++) {
                if (hash('sha256', $challenge['salt'].$n) === $challenge['challenge']) {
                    $number = $n;
                    break;
                }
            }
        }
        $this->assertNotNull($number, 'the challenge can be solved');

        return base64_encode(json_encode([
            'algorithm' => 'SHA-256', 'challenge' => $challenge['challenge'], 'salt' => $challenge['salt'],
            'number' => $number, 'signature' => $challenge['signature'],
        ]));
    }

    public function test_the_challenge_endpoint_is_public_and_not_cached(): void
    {
        $response = $this->getJson(route('captcha'))->assertOk();

        $this->assertSame('SHA-256', $response->json('algorithm'));
        $this->assertSame(ProofOfWork::LEVELS['low'], $response->json('maxnumber'));
        $this->assertMatchesRegularExpression('/^[0-9a-f]{24}\?expires=\d+$/', $response->json('salt'));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
    }

    public function test_sign_in_needs_a_solved_captcha_which_works_once(): void
    {
        $login = ['email' => $this->operator->email, 'password' => 'Correct-Horse-9'];

        $this->get(route('login'))->assertOk()->assertSee('data-captcha="'.route('captcha').'"', false)->assertSee('captcha-worker.js', false);

        $this->from(route('login'))->post(route('login.store'), $login)
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors([ProofOfWork::FIELD => __('account.captcha_failed')])
            ->assertSessionHasInput('email', $this->operator->email)
            ->assertSessionMissing('_old_input.password');
        $this->assertGuest();

        $solution = $this->solve();
        $this->post(route('login.store'), $login + [ProofOfWork::FIELD => $solution])->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($this->operator);

        // The same solution cannot be used again.
        $this->post(route('logout'));
        $this->post(route('login.store'), $login + [ProofOfWork::FIELD => $solution])->assertSessionHasErrors(ProofOfWork::FIELD);
        $this->assertGuest();
    }

    public function test_wrong_forged_or_expired_solutions_are_refused(): void
    {
        $captcha = app(ProofOfWork::class);
        $challenge = $captcha->challenge();
        $right = json_decode(base64_decode($this->solve($challenge)), true);

        $variants = [
            'wrong number' => ['number' => $right['number'] + 1],
            'forged signature' => ['signature' => str_repeat('0', 64)],
            'own challenge' => ['challenge' => hash('sha256', $right['salt'].'5'), 'number' => 5],
            'number as text' => ['number' => (string) $right['number']],
        ];
        foreach ($variants as $why => $change) {
            $this->assertFalse($captcha->verify(base64_encode(json_encode(array_merge($right, $change)))), $why);
        }
        $this->assertFalse($captcha->verify('not base64 json'));
        $this->assertFalse($captcha->verify(null));

        // An expired challenge, even correctly solved and signed.
        $this->travel(ProofOfWork::TTL_MINUTES + 1)->minutes();
        $this->assertFalse($captcha->verify(base64_encode(json_encode($right))), 'expired');
    }

    public function test_the_request_form_and_password_reset_ask_for_it_too(): void
    {
        $this->general->update(['portal_enabled' => true]);
        $request = ['name' => 'Wendy Web', 'email' => 'wendy@example.org', 'queue_id' => (string) $this->general->id,
            'body' => 'Help', 'started' => Crypt::encryptString((string) (time() - 20))];

        $this->get(route('home'))->assertOk()->assertSee('data-captcha=', false);
        $this->post(route('request.store'), $request)->assertSessionHasErrors(ProofOfWork::FIELD);
        $this->post(route('request.store'), $request + [ProofOfWork::FIELD => $this->solve()])->assertSessionHasNoErrors();

        $this->get(route('password.request'))->assertOk()->assertSee('data-captcha=', false);
        $this->post(route('password.email'), ['email' => $this->operator->email])->assertSessionHasErrors(ProofOfWork::FIELD);
        $this->post(route('password.email'), ['email' => $this->operator->email, ProofOfWork::FIELD => $this->solve()])
            ->assertSessionHasNoErrors()->assertSessionHas('status');
    }

    public function test_forms_without_the_captcha_do_not_ask_for_it(): void
    {
        app(Settings::class)->set('captcha_forms', ['request']);

        $this->get(route('login'))->assertOk()->assertDontSee('data-captcha=', false);
        $this->post(route('login.store'), ['email' => $this->operator->email, 'password' => 'Correct-Horse-9'])->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($this->operator);
    }
}
