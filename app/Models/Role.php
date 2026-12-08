<?php

namespace App\Models;

use App\Auth\Permissions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A named set of permissions. The built-in roles "admin", "operator" and
 * "customer" have a key and cannot be deleted; the admin role always has
 * every staff permission so nobody can lock the administration out, except
 * the opt-in ones (Permissions::OPT_IN, e.g. the audit log).
 */
class Role extends Model
{
    public const ADMIN = 'admin';

    public const OPERATOR = 'operator';

    public const CUSTOMER = 'customer';

    protected $fillable = ['key', 'name', 'kind', 'permissions'];

    protected $attributes = [
        'key' => null,
        'kind' => 'staff',
        'permissions' => '[]',
    ];

    protected function casts(): array
    {
        return ['permissions' => 'array'];
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public static function system(string $key): ?self
    {
        return static::where('key', $key)->first();
    }

    public function isSystem(): bool
    {
        return $this->key !== null;
    }

    public function isAdmin(): bool
    {
        return $this->key === self::ADMIN;
    }

    /**
     * The permissions this role grants (known ones only).
     *
     * @return list<string>
     */
    public function grants(): array
    {
        if ($this->isAdmin()) {
            return array_values(array_filter(
                Permissions::forKind('staff'),
                fn (string $p) => ! in_array($p, Permissions::OPT_IN, true) || in_array($p, (array) $this->permissions, true),
            ));
        }

        return array_values(array_intersect(Permissions::forKind($this->kind), (array) $this->permissions));
    }
}
