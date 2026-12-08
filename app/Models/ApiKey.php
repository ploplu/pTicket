<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * A REST API key. It acts as its staff user (same queue access) limited to
 * its scopes. The full key looks like "tk_<prefix>_<secret>"; only the
 * prefix (for lookup) and a SHA-256 hash of the secret are stored.
 */
class ApiKey extends Model
{
    public const SCOPES = ['tickets:read', 'tickets:write'];

    /** Keys the Thunderbird add-on gets when an agent signs in there. */
    public const CLIENT_THUNDERBIRD = 'thunderbird';

    protected $fillable = ['name', 'key_prefix', 'key_hash', 'scopes', 'user_id', 'client', 'expires_at'];

    protected $hidden = ['key_hash'];

    protected function casts(): array
    {
        return [
            'scopes' => 'array',
            'last_used_at' => 'datetime',
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @param  list<string>  $scopes
     * @return array{0: ApiKey, 1: string} the stored key and the plain key (shown once)
     */
    public static function generate(User $user, string $name, array $scopes, ?\DateTimeInterface $expiresAt = null, ?string $client = null): array
    {
        $prefix = Str::lower(Str::random(8));
        $secret = Str::random(40);

        $key = static::create([
            'name' => $name,
            'key_prefix' => $prefix,
            'key_hash' => hash('sha256', $secret),
            'scopes' => array_values(array_intersect($scopes, self::SCOPES)),
            'user_id' => $user->id,
            'client' => $client,
            'expires_at' => $expiresAt,
        ]);

        return [$key, "tk_{$prefix}_{$secret}"];
    }

    /**
     * The active key matching a plain key, if any.
     */
    public static function findByPlain(string $plain): ?self
    {
        if (! preg_match('/^tk_([a-z0-9]{8})_([A-Za-z0-9]{40})$/', $plain, $m)) {
            return null;
        }

        $key = static::with('user')->where('key_prefix', $m[1])->first();

        if (! $key || ! hash_equals($key->key_hash, hash('sha256', $m[2]))) {
            return null;
        }

        return $key->isActive() ? $key : null;
    }

    /** Signs the key out (no-op when it already is). */
    public function revoke(): void
    {
        if (! $this->revoked_at) {
            $this->forceFill(['revoked_at' => now()])->save();
        }
    }

    public function isActive(): bool
    {
        return $this->revoked_at === null
            && ($this->expires_at === null || $this->expires_at->isFuture())
            && $this->user?->is_active
            && $this->user->isStaff();
    }

    public function can(string $scope): bool
    {
        return in_array($scope, (array) $this->scopes, true);
    }
}
