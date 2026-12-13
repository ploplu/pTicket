<?php

namespace Tests\Feature\Auth;

use App\Auth\Directory\Directory;
use App\Auth\Directory\DirectorySettings;
use App\Auth\Directory\DirectoryUser;
use App\Auth\Directory\LdapDirectory;
use App\Models\AuditLog;
use App\Models\Group;
use App\Models\Role;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Password;
use Tests\Concerns\InstalledApp;
use Tests\TestCase;

class DirectoryLoginTest extends TestCase
{
    use InstalledApp;

    private const AGENTS = 'CN=Helpdesk-Agents,OU=Groups,DC=example,DC=local';

    private const ADMINS = 'CN=Helpdesk-Admins,OU=Groups,DC=example,DC=local';

    /** People in the fake directory: login => [password, groups]. */
    private array $people = [];

    private Group $support;

    protected function setUp(): void
    {
        parent::setUp();
        $this->support = Group::create(['name' => 'Second level']);

        $this->people = [
            'jdoe' => ['Secret-1', [self::AGENTS]],
            'boss' => ['Secret-2', [self::ADMINS, self::AGENTS]],
            'visitor' => ['Secret-3', []],
        ];

        $test = $this;
        $this->app->instance(Directory::class, new class($test) implements Directory
        {
            public function __construct(private readonly DirectoryLoginTest $test) {}

            public function authenticate(string $login, string $password, array $groupDns): ?DirectoryUser
            {
                return $this->test->lookup($login, $password, $groupDns);
            }

            public function test(): string
            {
                return 'ok';
            }
        });

        app(DirectorySettings::class)->save([
            'enabled' => true, 'type' => 'ad', 'host' => 'dc01.example.local', 'port' => 636, 'encryption' => 'ldaps',
            'base_dn' => 'DC=example,DC=local', 'bind_dn' => 'CN=svc', 'bind_password' => 'svc-pass',
            'user_filter' => '(objectClass=user)', 'login_attribute' => 'sAMAccountName', 'email_attribute' => 'mail', 'name_attribute' => 'displayName',
            'mappings' => [
                ['group_dn' => self::ADMINS, 'role_id' => Role::system('admin')->id, 'group_ids' => []],
                ['group_dn' => self::AGENTS, 'role_id' => Role::system('operator')->id, 'group_ids' => [$this->support->id]],
            ],
        ]);
    }

    public function lookup(string $login, string $password, array $groupDns): ?DirectoryUser
    {
        $login = preg_replace('/@example\.com$/', '', strtolower($login));
        [$secret, $groups] = $this->people[$login] ?? [null, []];

        return $secret !== null && hash_equals($secret, $password)
            ? new DirectoryUser("CN={$login},OU=People,DC=example,DC=local", $login, "{$login}@example.com", ucfirst($login).' Directory', array_values(array_intersect(array_map('strtolower', $groupDns), array_map('strtolower', $groups))))
            : null;
    }

    private function signIn(string $login, string $password)
    {
        return $this->post(route('login.store'), ['email' => $login, 'password' => $password]);
    }

    public function test_group_members_get_an_account_with_the_mapped_role_and_groups(): void
    {
        $this->get(route('login'))->assertSee(__('account.email_or_username'));

        $this->signIn('jdoe', 'Secret-1')->assertRedirect(route('mfa.setup')); // MFA stays on for directory accounts

        $user = User::where('email', 'jdoe@example.com')->sole();
        $this->assertTrue($user->usesDirectory());
        $this->assertNull($user->password);
        $this->assertSame('jdoe', $user->directory_username);
        $this->assertSame('Jdoe Directory', $user->name);
        $this->assertSame(Role::system('operator')->id, $user->role_id);
        $this->assertSame([$this->support->id], $user->groups()->pluck('groups.id')->all());
        $this->assertSame(1, AuditLog::where('action', 'auth.directory_created')->count());

        // The first matching group decides the role.
        $this->signIn('boss@example.com', 'Secret-2');
        $boss = User::where('email', 'boss@example.com')->sole();
        $this->assertTrue($boss->isAdmin());
        $this->assertSame([$this->support->id], $boss->groups()->pluck('groups.id')->all());
    }

    public function test_directory_accounts_sign_in_when_local_passwords_are_switched_off(): void
    {
        app(\App\Support\LocalLogin::class)->save(['staff' => false, 'customers' => false]);
        $local = User::factory()->operator()->create(['mfa_enabled' => false]);

        $this->get(route('login'))->assertSee('name="password"', false);
        $this->signIn('jdoe', 'Secret-1')->assertRedirect(route('mfa.setup'));
        auth()->logout();
        $this->signIn($local->email, 'password')->assertSessionHasErrors(['email' => __('account.local_login_disabled')]);
    }

    public function test_wrong_passwords_and_people_outside_the_groups_are_refused(): void
    {
        $this->signIn('jdoe', 'wrong')->assertSessionHasErrors(['email' => __('auth.failed')]);
        $this->signIn('jdoe', '')->assertSessionHasErrors('password');
        $this->signIn('visitor', 'Secret-3')->assertSessionHasErrors(['email' => __('account.directory_denied')]);
        $this->signIn('nobody', 'x')->assertSessionHasErrors(['email' => __('auth.failed')]);

        $this->assertSame(0, User::whereIn('email', ['visitor@example.com', 'nobody@example.com'])->count());
        $this->assertGuest();
    }

    public function test_the_directory_decides_again_at_every_sign_in(): void
    {
        $this->signIn('jdoe', 'Secret-1');
        auth()->logout();
        $user = User::where('email', 'jdoe@example.com')->sole();
        $user->forceFill(['mfa_enabled' => false])->save();

        // Promoted in the directory: admin at the next sign-in.
        $this->people['jdoe'][1] = [self::ADMINS];
        $this->signIn('jdoe', 'Secret-1')->assertRedirect(route('home'));
        $this->assertTrue($user->fresh()->isAdmin());
        $this->assertSame([], $user->groups()->pluck('groups.id')->all());
        auth()->logout();

        // Removed from every group: refused, although the account still exists.
        $this->people['jdoe'][1] = [];
        $this->signIn('jdoe', 'Secret-1')->assertSessionHasErrors(['email' => __('account.directory_denied')]);
        $this->assertGuest();

        // Directory sign-in switched off: directory accounts cannot sign in at all.
        $this->people['jdoe'][1] = [self::AGENTS];
        app(DirectorySettings::class)->save(['enabled' => false, 'bind_password' => null] + app(DirectorySettings::class)->all());
        $this->signIn('jdoe', 'Secret-1')->assertSessionHasErrors('email');
        $this->assertGuest();

        // Deactivated here: refused even with the right directory password.
        app(DirectorySettings::class)->save(['enabled' => true, 'bind_password' => null] + app(DirectorySettings::class)->all());
        $user->forceFill(['is_active' => false])->save();
        $this->signIn('jdoe', 'Secret-1')->assertSessionHasErrors(['email' => __('account.disabled')]);
    }

    public function test_local_accounts_are_untouched_and_never_taken_over(): void
    {
        // A local operator with the same address as a directory person keeps the local password.
        $local = User::factory()->operator()->create(['email' => 'jdoe@example.com', 'password' => 'Local-Pass-1', 'mfa_enabled' => false]);

        $this->signIn('jdoe@example.com', 'Secret-1')->assertSessionHasErrors('email');
        $this->signIn('jdoe', 'Secret-1')->assertSessionHasErrors(['email' => __('account.directory_denied')]);
        $this->assertFalse($local->fresh()->usesDirectory());
        $this->signIn('jdoe@example.com', 'Local-Pass-1')->assertRedirect(route('home'));
    }

    public function test_directory_accounts_have_no_local_password(): void
    {
        $this->signIn('jdoe', 'Secret-1');
        $user = User::where('email', 'jdoe@example.com')->sole();
        $user->forceFill(['mfa_enabled' => false])->save();

        // No reset link, and no password from the account page or by an admin.
        $this->post(route('password.email'), ['email' => 'jdoe@example.com'])->assertSessionHas('status');
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => 'jdoe@example.com']);
        $token = Password::broker()->createToken($user);
        $this->post(route('password.update'), ['token' => $token, 'email' => 'jdoe@example.com', 'password' => 'NewPassword123', 'password_confirmation' => 'NewPassword123'])
            ->assertForbidden();

        $this->actingAs($user)->get(route('account.security'))->assertSee(__('account.directory_password'));
        $this->actingAs($user)->put(route('account.security.password'), ['current_password' => 'x', 'password' => 'NewPassword123', 'password_confirmation' => 'NewPassword123'])
            ->assertForbidden();

        $admin = User::factory()->admin()->create(['mfa_enabled' => false]);
        $this->actingAs($admin)->get(route('admin.staff.edit', $user))->assertOk()
            ->assertSee(__('admin.staff.directory_account', ['login' => 'jdoe']))
            ->assertDontSee('name="password"', false);
        $this->actingAs($admin)->post(route('admin.staff.password-link', $user))->assertSessionHasErrors('staff');
        $this->assertNull($user->fresh()->password);
    }

    public function test_only_the_admin_role_configures_the_directory(): void
    {
        $admin = User::factory()->admin()->create(['mfa_enabled' => false]);
        $roleManager = Role::create(['name' => 'Everything', 'kind' => 'staff', 'permissions' => \App\Auth\Permissions::forKind('staff')]);
        $almostAdmin = User::factory()->operator()->create(['mfa_enabled' => false, 'role_id' => $roleManager->id]);

        $this->actingAs($almostAdmin)->get(route('admin.directory.edit'))->assertForbidden();
        $this->actingAs($almostAdmin)->get(route('admin.index'))->assertDontSee(route('admin.directory.edit'), false);

        $this->actingAs($admin)->get(route('admin.directory.edit'))->assertOk()
            ->assertSee('dc01.example.local')->assertSee(self::AGENTS)->assertDontSee('svc-pass')
            ->assertSee(__('admin.secret_kept'));

        // Saving without a new password keeps the stored one (encrypted at rest).
        $form = [
            'enabled' => '1', 'type' => 'ldap', 'host' => 'ldap.example.org', 'port' => '636', 'encryption' => 'ldaps',
            'base_dn' => 'dc=example,dc=org', 'bind_dn' => 'cn=svc,dc=example,dc=org', 'bind_password' => '',
            'user_filter' => '(objectClass=inetOrgPerson)', 'login_attribute' => 'uid', 'email_attribute' => 'mail', 'name_attribute' => 'cn',
            'mappings' => [['group_dn' => 'cn=helpdesk,ou=groups,dc=example,dc=org', 'role_id' => (string) Role::system('operator')->id], ['group_dn' => '']],
        ];
        $this->actingAs($admin)->put(route('admin.directory.update'), $form)->assertSessionHasNoErrors();
        $config = app(DirectorySettings::class);
        $this->assertSame('svc-pass', $config->bindPassword());
        $this->assertStringNotContainsString('svc-pass', json_encode(app(Settings::class)->get(DirectorySettings::SETTING)));
        $this->assertSame([['group_dn' => 'cn=helpdesk,ou=groups,dc=example,dc=org', 'role_id' => Role::system('operator')->id, 'group_ids' => []]], $config->mappings());

        // Invalid values: a customer role, a filter injection in an attribute name, no groups.
        $this->actingAs($admin)->put(route('admin.directory.update'), ['mappings' => [['group_dn' => 'cn=x', 'role_id' => (string) Role::system('customer')->id]]] + $form)
            ->assertSessionHasErrors('mappings.0.role_id');
        $this->actingAs($admin)->put(route('admin.directory.update'), ['login_attribute' => 'uid)(objectClass=*'] + $form)
            ->assertSessionHasErrors('login_attribute');
        $this->actingAs($admin)->put(route('admin.directory.update'), ['mappings' => []] + $form)->assertSessionHasErrors('mappings');

        // The test button reports the matched groups without creating anyone.
        $this->actingAs($admin)->post(route('admin.directory.test'), ['test_login' => 'visitor', 'test_password' => 'Secret-3'])
            ->assertSessionHas('directory_test');
        $this->assertSame(0, User::where('email', 'visitor@example.com')->count());
    }

    public function test_the_real_directory_refuses_empty_passwords_before_connecting(): void
    {
        // An empty password would be an anonymous bind, which many servers accept.
        $this->assertNull(app(LdapDirectory::class)->authenticate('jdoe', '', [self::AGENTS]));
    }
}
