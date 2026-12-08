<?php

namespace App\Models;

use App\Enums\UserType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A customer company. Customers whose address is in one of its domains join
 * it automatically. With "shared", its customers see (and answer) each
 * other's tickets in the portal.
 */
class Organization extends Model
{
    protected $fillable = ['name', 'domains', 'shared', 'note'];

    protected $attributes = [
        'domains' => null,
        'shared' => false,
        'note' => null,
    ];

    protected function casts(): array
    {
        return ['shared' => 'boolean'];
    }

    public function members(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * @return list<string> lower-case domains
     */
    public function domainList(): array
    {
        return self::parseDomains((string) $this->domains);
    }

    /**
     * @return list<string>
     */
    public static function parseDomains(string $text): array
    {
        return array_values(array_unique(array_filter(array_map(
            fn ($d) => strtolower(ltrim(trim($d), '@')),
            preg_split('/[\s,;]+/', $text) ?: [],
        ))));
    }

    /**
     * The organization an address belongs to by its domain (exact domain match).
     */
    public static function forEmail(?string $email): ?self
    {
        $domain = strtolower((string) substr(strrchr((string) $email, '@') ?: '', 1));
        if ($domain === '') {
            return null;
        }

        return static::whereNotNull('domains')->get()->first(fn (self $o) => in_array($domain, $o->domainList(), true));
    }

    /**
     * Puts the customers of its domains who have no organization yet into this one.
     */
    public function claimCustomers(): int
    {
        $count = 0;
        foreach ($this->domainList() as $domain) {
            $count += User::where('type', UserType::Customer)->whereNull('organization_id')
                ->where('email', 'like', '%@'.str_replace(['%', '_'], ['\%', '\_'], $domain))
                ->update(['organization_id' => $this->id]);
        }

        return $count;
    }
}
