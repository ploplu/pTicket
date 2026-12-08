<?php

namespace App\Auth\Directory;

use App\Enums\UserType;
use App\Models\Role;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Signs staff in through the directory. Who may sign in, with which role and
 * helpdesk groups, follows the configured group mappings and is checked again
 * at every sign-in: someone removed from the directory groups is refused, and
 * role and groups follow the directory.
 *
 * Only people without a local account are handled here; existing local
 * accounts keep signing in with their local password.
 */
class DirectoryLogin
{
    public const DENIED = 'denied';

    public function __construct(
        private readonly DirectorySettings $config,
        private readonly Directory $directory,
    ) {}

    public function enabled(): bool
    {
        return $this->config->enabled();
    }

    /**
     * The local account that signs in through the directory with this login, if any.
     */
    public function accountFor(string $login): ?User
    {
        return User::query()
            ->where('auth_source', 'directory')
            ->where(fn ($q) => $q->where('email', strtolower($login))->orWhere('directory_username', $login))
            ->first();
    }

    /**
     * @return User|string|null the signed-in account, DENIED (right password, no allowed group), or null (wrong)
     */
    public function attempt(string $login, string $password): User|string|null
    {
        if (! $this->enabled()) {
            return null;
        }

        $mappings = $this->config->mappings();

        try {
            $person = $this->directory->authenticate($login, $password, array_column($mappings, 'group_dn'));
        } catch (DirectoryException $e) {
            Log::error('Directory sign-in failed.', ['error' => $e->getMessage()]);

            return null;
        }

        if (! $person) {
            return null;
        }

        $matching = array_values(array_filter($mappings, fn ($m) => in_array(strtolower($m['group_dn']), $person->groups, true)));
        $role = $matching ? Role::whereKey($matching[0]['role_id'])->where('kind', 'staff')->first() : null;

        if (! $role || ! filter_var($person->email, FILTER_VALIDATE_EMAIL)) {
            app(Audit::class)->record('auth.directory_denied', null, ['login' => mb_substr($login, 0, 255), 'reason' => $role ? 'no_email' : 'no_group']);

            return self::DENIED;
        }

        $groupIds = array_values(array_unique(array_merge(...array_map(fn ($m) => array_map('intval', (array) ($m['group_ids'] ?? [])), $matching))));

        return $this->sync($person, $role, $groupIds);
    }

    /**
     * @param  list<int>  $groupIds
     */
    private function sync(DirectoryUser $person, Role $role, array $groupIds): User|string
    {
        $user = User::query()->where('auth_source', 'directory')
            ->where(fn ($q) => $q->where('directory_dn', $person->dn)->orWhere('email', $person->email))
            ->first();

        // The address belongs to a local account (customer or staff): never take it over.
        if (! $user && User::where('email', $person->email)->exists()) {
            app(Audit::class)->record('auth.directory_denied', null, ['login' => $person->username, 'reason' => 'local_account']);

            return self::DENIED;
        }

        return DB::transaction(function () use ($user, $person, $role, $groupIds) {
            $user ??= new User;
            $created = ! $user->exists;
            $before = $user->exists ? ['role' => $user->role_id, 'groups' => $user->groups()->pluck('groups.id')->sort()->values()->all()] : null;

            $user->forceFill([
                'name' => $person->name,
                'email' => $person->email,
                'password' => null,
                'auth_source' => 'directory',
                'directory_username' => $person->username,
                'directory_dn' => $person->dn,
                'type' => $role->isAdmin() ? UserType::Admin : UserType::Operator,
                'role_id' => $role->id,
            ])->save();
            $user->groups()->sync($groupIds);
            $user->refreshAccess();

            $after = ['role' => $role->id, 'groups' => collect($groupIds)->sort()->values()->all()];
            if ($created) {
                app(Audit::class)->record('auth.directory_created', $user, ['role' => $role->name, 'groups' => $groupIds], $user);
            } elseif ($before !== $after) {
                app(Audit::class)->record('auth.directory_synced', $user, ['role' => $role->name, 'groups' => $groupIds], $user);
            }

            return $user;
        });
    }
}
