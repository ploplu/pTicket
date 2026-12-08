<?php

namespace Tests\Feature\Auth;

use App\Auth\Microsoft\MicrosoftSettings;
use App\Models\ApiKey;
use App\Models\Role;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InstalledApp;
use Tests\TestCase;

class MicrosoftLoginTest extends TestCase
{
    use InstalledApp;

    private const TENANT = '11111111-2222-3333-4444-555555555555';

    private const CLIENT = 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee';

    protected function setUp(): void
    {
        parent::setUp();
        app(MicrosoftSettings::class)->save(['enabled' => true, 'tenant_id' => self::TENANT, 'client_id' => self::CLIENT, 'client_secret' => 'shh']);
    }

    private const AGENTS_GROUP = 'a6e1c3d2-0b4f-4e6a-9d21-7c3b5e8f1a90';

    private const ADMINS_GROUP = 'b7f2d4e3-1c5a-4f7b-8e32-8d4c6f9a2b01';

    /**
     * Fakes Microsoft: the token endpoint, Graph /me answering with this account,
     * and checkMemberGroups answering with $memberOf (null: that call fails).
     */
    private function microsoftAnswers(array $me, ?array $memberOf = []): void
    {
        Http::fake([
            'login.microsoftonline.com/*' => Http::response(['access_token' => 'at-1', 'token_type' => 'Bearer']),
            'graph.microsoft.com/v1.0/me/checkMemberGroups' => $memberOf === null ? Http::response(['error' => ['code' => 'Authorization_RequestDenied']], 403) : Http::response(['value' => $memberOf]),
            'graph.microsoft.com/*' => Http::response($me + ['id' => 'oid-1', 'displayName' => 'Jane Doe', 'mail' => 'jane@example.com', 'userPrincipalName' => 'jane@example.com', 'userType' => 'Member']),
        ]);
    }

    /** Starts the sign-in like the button does; returns the state Microsoft would send back. */
    private function startSignIn(): string
    {
        $location = $this->get(route('login.microsoft'))->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith('https://login.microsoftonline.com/'.self::TENANT.'/oauth2/v2.0/authorize?', $location);
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $this->assertSame(self::CLIENT, $query['client_id']);
        $this->assertSame('S256', $query['code_challenge_method']);
        $this->assertSame(route('login.microsoft.callback'), $query['redirect_uri']);

        return $query['state'];
    }

    public function test_the_login_page_offers_microsoft_only_when_enabled(): void
    {
        $this->get(route('login'))->assertSee(__('account.microsoft_sign_in'))->assertSee(route('login.microsoft'), false);

        app(MicrosoftSettings::class)->save(['enabled' => false, 'tenant_id' => self::TENANT, 'client_id' => self::CLIENT, 'client_secret' => null]);
        $this->get(route('login'))->assertDontSee(__('account.microsoft_sign_in'));
        $this->get(route('login.microsoft'))->assertNotFound();
    }

    public function test_an_existing_agent_signs_in_and_gets_linked_without_the_second_factor(): void
    {
        $jane = User::factory()->operator()->create(['email' => 'jane@example.com', 'mfa_enabled' => true, 'mfa_method' => 'totp']);
        $this->microsoftAnswers([]);

        $state = $this->startSignIn();
        $this->get(route('login.microsoft.callback', ['code' => 'c-1', 'state' => $state]))->assertRedirect(route('home'));

        $this->assertAuthenticatedAs($jane);
        $this->assertSame('oid-1', $jane->fresh()->microsoft_oid);
        Http::assertSent(fn ($request) => str_contains($request->url(), '/token') && $request['code'] === 'c-1' && $request['client_secret'] === 'shh' && strlen($request['code_verifier']) === 64);
    }

    public function test_later_sign_ins_follow_the_linked_microsoft_account(): void
    {
        $jane = User::factory()->operator()->create(['email' => 'jane@example.com', 'mfa_enabled' => false, 'microsoft_oid' => 'oid-1']);

        // The address changed in Microsoft: the link still finds her.
        $this->microsoftAnswers(['mail' => 'jane.doe@example.com']);
        $this->get(route('login.microsoft.callback', ['code' => 'c', 'state' => $this->startSignIn()]));
        $this->assertAuthenticatedAs($jane);
    }

    public function test_another_microsoft_account_with_the_same_address_is_refused(): void
    {
        User::factory()->operator()->create(['email' => 'jane@example.com', 'mfa_enabled' => false, 'microsoft_oid' => 'oid-original']);
        $this->microsoftAnswers(['id' => 'oid-other']);

        $this->get(route('login.microsoft.callback', ['code' => 'c', 'state' => $this->startSignIn()]))
            ->assertRedirect(route('login'))->assertSessionHasErrors(['email' => __('account.microsoft_other_account')]);
        $this->assertGuest();
    }

    /** @return array<string, array{0: array<string, mixed>, 1: ?callable, 2: string}> */
    public static function refusals(): array
    {
        return [
            'no account' => [[], null, 'account.microsoft_no_account'],
            'customer' => [[], fn () => User::factory()->create(['email' => 'jane@example.com']), 'account.microsoft_no_account'],
            'guest' => [['userType' => 'Guest'], fn () => User::factory()->operator()->create(['email' => 'jane@example.com']), 'account.microsoft_guest'],
            'disabled' => [[], fn () => User::factory()->operator()->create(['email' => 'jane@example.com', 'is_active' => false]), 'account.disabled'],
        ];
    }

    #[DataProvider('refusals')]
    public function test_refusals(array $me, ?callable $account, string $message): void
    {
        $account && $account();
        $this->microsoftAnswers($me);

        $this->get(route('login.microsoft.callback', ['code' => 'c', 'state' => $this->startSignIn()]))
            ->assertRedirect(route('login'))->assertSessionHasErrors(['email' => __($message)]);
        $this->assertGuest();
    }

    private function onlyGroups(): void
    {
        app(MicrosoftSettings::class)->save(['enabled' => true, 'tenant_id' => self::TENANT, 'client_id' => self::CLIENT, 'client_secret' => 'shh',
            'groups' => [['id' => self::AGENTS_GROUP, 'name' => 'Helpdesk-Agents'], ['id' => self::ADMINS_GROUP, 'name' => 'Helpdesk-Admins']]]);
    }

    public function test_with_groups_members_of_one_of_them_sign_in(): void
    {
        $this->onlyGroups();
        $jane = User::factory()->operator()->create(['email' => 'jane@example.com', 'mfa_enabled' => false]);
        // Graph answers in upper case here: the comparison ignores case.
        $this->microsoftAnswers([], [strtoupper(self::ADMINS_GROUP)]);

        $this->get(route('login.microsoft.callback', ['code' => 'c', 'state' => $this->startSignIn()]))->assertRedirect(route('home'));

        $this->assertAuthenticatedAs($jane);
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/me/checkMemberGroups')
            && $request['groupIds'] === [self::AGENTS_GROUP, self::ADMINS_GROUP]
            && $request->hasHeader('Authorization', 'Bearer at-1'));
    }

    public function test_with_groups_others_are_refused_and_not_linked(): void
    {
        $this->onlyGroups();
        $jane = User::factory()->operator()->create(['email' => 'jane@example.com', 'mfa_enabled' => false]);
        $this->microsoftAnswers([], []);

        $this->get(route('login.microsoft.callback', ['code' => 'c', 'state' => $this->startSignIn()]))
            ->assertRedirect(route('login'))->assertSessionHasErrors(['email' => __('account.microsoft_no_group')]);

        $this->assertGuest();
        $this->assertNull($jane->fresh()->microsoft_oid);
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.microsoft_denied']);
    }

    public function test_with_groups_a_linked_account_that_left_them_is_refused(): void
    {
        $this->onlyGroups();
        User::factory()->operator()->create(['email' => 'jane@example.com', 'mfa_enabled' => false, 'microsoft_oid' => 'oid-1']);
        $this->microsoftAnswers([], []);

        $this->get(route('login.microsoft.callback', ['code' => 'c', 'state' => $this->startSignIn()]))
            ->assertSessionHasErrors(['email' => __('account.microsoft_no_group')]);
        $this->assertGuest();
    }

    public function test_with_groups_a_failing_group_check_refuses(): void
    {
        $this->onlyGroups();
        User::factory()->operator()->create(['email' => 'jane@example.com', 'mfa_enabled' => false]);
        $this->microsoftAnswers([], null);

        $this->get(route('login.microsoft.callback', ['code' => 'c', 'state' => $this->startSignIn()]))
            ->assertSessionHasErrors(['email' => __('account.microsoft_failed')]);
        $this->assertGuest();
    }

    public function test_without_groups_no_group_check_is_made(): void
    {
        User::factory()->operator()->create(['email' => 'jane@example.com', 'mfa_enabled' => false]);
        $this->microsoftAnswers([]);

        $this->get(route('login.microsoft.callback', ['code' => 'c', 'state' => $this->startSignIn()]));

        $this->assertAuthenticated();
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'checkMemberGroups'));
    }

    public function test_the_add_on_is_refused_outside_the_groups(): void
    {
        $this->onlyGroups();
        User::factory()->operator()->create(['email' => 'jane@example.com']);
        $this->microsoftAnswers([], []);

        $start = $this->postJson(route('api.addon.microsoft'))->json();
        parse_str((string) parse_url($this->post($start['url'])->headers->get('Location'), PHP_URL_QUERY), $query);
        $this->get(route('login.microsoft.callback', ['code' => 'c', 'state' => $query['state']]))->assertSee(__('account.microsoft_no_group'));

        $this->postJson(route('api.addon.microsoft.poll'), ['token' => $start['token']])
            ->assertJsonValidationErrors(['email' => __('account.microsoft_no_group')]);
        $this->assertSame(0, ApiKey::count());
    }

    public function test_admins_set_the_groups(): void
    {
        $admin = User::factory()->admin()->create(['mfa_enabled' => false]);
        $form = ['enabled' => '1', 'tenant_id' => self::TENANT, 'client_id' => self::CLIENT];

        $this->actingAs($admin)->put(route('admin.microsoft.update'), $form + ['groups' => [
            ['id' => strtoupper(self::AGENTS_GROUP), 'name' => ' Helpdesk-Agents '],
            ['id' => '', 'name' => 'ignored, no id'],
            ['id' => self::AGENTS_GROUP, 'name' => 'duplicate'],
        ]])->assertSessionHasNoErrors();
        $this->assertSame([['id' => self::AGENTS_GROUP, 'name' => 'Helpdesk-Agents']], app(MicrosoftSettings::class)->groups());

        $this->actingAs($admin)->get(route('admin.microsoft.edit'))
            ->assertSee(self::AGENTS_GROUP)->assertSee('Helpdesk-Agents')->assertSee(__('admin.microsoft.groups_on'))
            ->assertSee('name="groups[2][id]"', false); // the saved row plus two empty ones

        $this->actingAs($admin)->put(route('admin.microsoft.update'), $form + ['groups' => [['id' => 'Helpdesk-Agents']]])
            ->assertSessionHasErrors('groups.0.id');

        $many = array_map(fn ($i) => ['id' => sprintf('00000000-0000-0000-0000-%012d', $i)], range(1, 21));
        $this->actingAs($admin)->put(route('admin.microsoft.update'), $form + ['groups' => $many])->assertSessionHasErrors('groups');

        // Emptying all rows lets every member of the tenant in again.
        $this->actingAs($admin)->put(route('admin.microsoft.update'), $form + ['groups' => [['id' => '', 'name' => '']]])->assertSessionHasNoErrors();
        $this->assertSame([], app(MicrosoftSettings::class)->groups());
        $this->actingAs($admin)->get(route('admin.microsoft.edit'))->assertSee(__('admin.microsoft.groups_off'));
    }

    public function test_a_wrong_state_or_a_failing_microsoft_is_refused(): void
    {
        User::factory()->operator()->create(['email' => 'jane@example.com']);

        $this->startSignIn();
        $this->get(route('login.microsoft.callback', ['code' => 'c', 'state' => 'forged']))
            ->assertSessionHasErrors(['email' => __('account.microsoft_expired')]);

        Http::fake(['*' => Http::response(['error' => 'invalid_grant'], 400)]);
        $this->get(route('login.microsoft.callback', ['code' => 'c', 'state' => $this->startSignIn()]))
            ->assertSessionHasErrors(['email' => __('account.microsoft_failed')]);

        $this->get(route('login.microsoft.callback', ['error' => 'access_denied', 'state' => $this->startSignIn()]))
            ->assertSessionHasErrors(['email' => __('account.microsoft_cancelled')]);
        $this->assertGuest();
    }

    public function test_the_add_on_signs_in_through_the_browser(): void
    {
        $jane = User::factory()->operator()->create(['email' => 'jane@example.com', 'mfa_enabled' => true, 'mfa_method' => 'totp']);
        $this->microsoftAnswers([]);

        $this->getJson(route('api.addon.config'))->assertExactJson(['microsoft' => true]);

        $start = $this->postJson(route('api.addon.microsoft'), ['device' => 'Windows'])->assertOk()->json();
        $this->assertMatchesRegularExpression('/^\d{4}$/', $start['check']);

        $this->postJson(route('api.addon.microsoft.poll'), ['token' => $start['token']])->assertExactJson(['status' => 'pending']);

        // The browser page shows the same number before going to Microsoft.
        $this->get($start['url'])->assertOk()->assertSee($start['check'])->assertSee('(Windows)');
        $location = $this->post($start['url'])->assertRedirect()->headers->get('Location');
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        $this->get(route('login.microsoft.callback', ['code' => 'c', 'state' => $query['state']]))
            ->assertOk()->assertSee(__('account.microsoft_addon_done', ['name' => $jane->name]));
        // Signing in the add-on does not sign in this browser.
        $this->assertGuest();

        $signedIn = $this->postJson(route('api.addon.microsoft.poll'), ['token' => $start['token']])->assertCreated()->json();
        $this->assertSame('signed_in', $signedIn['status']);
        $key = ApiKey::where('user_id', $jane->id)->sole();
        $this->assertSame(ApiKey::CLIENT_THUNDERBIRD, $key->client);
        $this->assertSame('Thunderbird (Windows)', $key->name);

        // The token works once; the browser link is used up.
        $this->postJson(route('api.addon.microsoft.poll'), ['token' => $start['token']])->assertJsonValidationErrors('token');
        $this->get($start['url'])->assertSee(__('account.microsoft_addon_expired'));
    }

    public function test_a_refused_browser_sign_in_reaches_the_add_on(): void
    {
        $this->microsoftAnswers([]); // no account for jane@example.com

        $start = $this->postJson(route('api.addon.microsoft'))->json();
        $location = $this->post($start['url'])->headers->get('Location');
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        $this->get(route('login.microsoft.callback', ['code' => 'c', 'state' => $query['state']]))
            ->assertOk()->assertSee(__('account.microsoft_no_account'));

        $this->postJson(route('api.addon.microsoft.poll'), ['token' => $start['token']])
            ->assertJsonValidationErrors(['email' => __('account.microsoft_no_account')]);
        $this->assertSame(0, ApiKey::count());
    }

    public function test_the_add_on_is_told_when_microsoft_is_off(): void
    {
        app(MicrosoftSettings::class)->save(['enabled' => false, 'tenant_id' => '', 'client_id' => '', 'client_secret' => null]);

        $this->getJson(route('api.addon.config'))->assertExactJson(['microsoft' => false]);
        $this->postJson(route('api.addon.microsoft'))->assertJsonValidationErrors(['email' => __('account.microsoft_disabled')]);
    }

    public function test_only_the_admin_role_configures_it_and_the_secret_stays_hidden(): void
    {
        $admin = User::factory()->admin()->create(['mfa_enabled' => false]);
        $everything = Role::create(['name' => 'Everything', 'kind' => 'staff', 'permissions' => \App\Auth\Permissions::forKind('staff')]);
        $almostAdmin = User::factory()->operator()->create(['mfa_enabled' => false, 'role_id' => $everything->id]);

        $this->actingAs($almostAdmin)->get(route('admin.microsoft.edit'))->assertForbidden();

        $this->actingAs($admin)->get(route('admin.microsoft.edit'))->assertOk()
            ->assertSee(self::TENANT)->assertSee(route('login.microsoft.callback'))->assertDontSee('shh')->assertSee(__('admin.secret_kept'));

        // An empty secret keeps the stored one, encrypted at rest.
        $this->actingAs($admin)->put(route('admin.microsoft.update'), ['enabled' => '1', 'tenant_id' => strtoupper(self::TENANT), 'client_id' => self::CLIENT, 'client_secret' => ''])
            ->assertSessionHasNoErrors();
        $this->assertSame('shh', app(MicrosoftSettings::class)->clientSecret());
        $this->assertSame(self::TENANT, app(MicrosoftSettings::class)->get('tenant_id'));
        $this->assertStringNotContainsString('shh', (string) DB::table('settings')->where('key', MicrosoftSettings::SETTING)->value('value'));

        $this->actingAs($admin)->put(route('admin.microsoft.update'), ['enabled' => '1', 'tenant_id' => 'contoso.com', 'client_id' => self::CLIENT])
            ->assertSessionHasErrors('tenant_id');

        app(Settings::class)->set(MicrosoftSettings::SETTING, []);
        $this->actingAs($admin)->put(route('admin.microsoft.update'), ['enabled' => '1', 'tenant_id' => self::TENANT, 'client_id' => self::CLIENT])
            ->assertSessionHasErrors('enabled');
    }

    public function test_admins_see_and_remove_the_link(): void
    {
        $admin = User::factory()->admin()->create(['mfa_enabled' => false]);
        $jane = User::factory()->operator()->create(['email' => 'jane@example.com', 'microsoft_oid' => 'oid-1']);

        $this->actingAs($admin)->get(route('admin.staff.edit', $jane))->assertSee(__('admin.microsoft.linked'));
        $this->actingAs($admin)->delete(route('admin.staff.microsoft-unlink', $jane))->assertSessionHas('status', __('admin.microsoft.unlinked'));
        $this->assertNull($jane->fresh()->microsoft_oid);
        $this->actingAs($admin)->get(route('admin.staff.edit', $jane))->assertSee(__('admin.microsoft.not_linked', ['email' => 'jane@example.com']));
    }
}
