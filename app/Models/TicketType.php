<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * What kind of ticket it is (incident, problem, request, …), managed by
 * admins. Exactly one type is the default for new tickets.
 */
class TicketType extends Model
{
    protected $fillable = ['name', 'slug', 'icon', 'position', 'active', 'is_default'];

    protected $attributes = [
        'icon' => null,
        'position' => 0,
        'active' => true,
        'is_default' => false,
    ];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'is_default' => 'boolean', 'position' => 'integer'];
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class, 'type_id');
    }

    public static function defaultId(): ?int
    {
        return static::where('is_default', true)->value('id');
    }

    /**
     * Types to choose from (plus the given one, even if inactive), in order.
     *
     * @return Collection<int, self>
     */
    public static function choices(?int $including = null): Collection
    {
        return static::query()->where('active', true)->when($including, fn ($q) => $q->orWhere('id', $including))
            ->orderBy('position')->orderBy('name')->get();
    }

    public function label(): string
    {
        return trim(($this->icon ? $this->icon.' ' : '').$this->name);
    }
}
