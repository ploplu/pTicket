<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A free-form label on tickets ("VIP", "refund", "bug"). Staff create tags
 * simply by using a new name; admins can rename, recolour, merge and delete them.
 */
class Tag extends Model
{
    /** Number of palette colours, styled as .tag-c0 … .tag-c7 in app.css. */
    public const COLORS = 8;

    public const MAX_LENGTH = 50;

    protected $fillable = ['name', 'color'];

    protected $casts = ['color' => 'integer'];

    protected static function booted(): void
    {
        static::saving(function (Tag $tag) {
            $tag->name = self::clean($tag->name);
            $tag->slug = self::slugFor($tag->name);
        });
    }

    public function tickets(): BelongsToMany
    {
        return $this->belongsToMany(Ticket::class, 'ticket_tag')->withPivot('created_at');
    }

    /**
     * Trims, collapses whitespace and drops commas (they separate tags in forms).
     */
    public static function clean(?string $name): string
    {
        $name = preg_replace('/[\s,]+/u', ' ', (string) $name);

        return mb_substr(trim((string) $name), 0, self::MAX_LENGTH);
    }

    public static function slugFor(string $name): string
    {
        return mb_strtolower(self::clean($name));
    }

    /**
     * "vip, Refund ,,vip" → ['vip', 'Refund']: cleaned, without empties or case-insensitive duplicates.
     *
     * @param  string|array<int, string>|null  $input
     * @return list<string>
     */
    public static function parse(string|array|null $input): array
    {
        $names = is_array($input) ? $input : explode(',', (string) $input);
        $unique = [];

        foreach ($names as $name) {
            $name = self::clean((string) $name);
            if ($name !== '') {
                $unique[self::slugFor($name)] ??= $name;
            }
        }

        return array_values($unique);
    }

    /**
     * The tags with these names, created where missing. New tags get a colour
     * derived from their name, so the same name always starts with the same colour.
     *
     * @param  list<string>  $names
     * @return Collection<int, Tag>
     */
    public static function findOrCreateMany(array $names): Collection
    {
        $names = self::parse($names);
        $existing = static::query()->whereIn('slug', array_map(self::slugFor(...), $names))->get()->keyBy('slug');

        return new Collection(array_map(
            fn (string $name) => $existing->get(self::slugFor($name))
                ?? static::create(['name' => $name, 'color' => crc32(self::slugFor($name)) % self::COLORS]),
            $names,
        ));
    }

    /**
     * Tag names to suggest to a user: every tag for admins, otherwise only tags
     * on tickets the user can see (a tag name can say more than intended).
     *
     * @return list<string>
     */
    public static function namesFor(User $user): array
    {
        return static::query()
            ->when(! $user->hasPermission('queue:all'), fn ($q) => $q->whereHas('tickets', fn ($t) => $t->visibleTo($user)))
            ->orderBy('slug')->pluck('name')->all();
    }
}
