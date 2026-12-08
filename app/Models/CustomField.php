<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An extra ticket property. Global when queue_id is null; otherwise it applies
 * to that queue and is inherited by all of its child queues.
 */
class CustomField extends Model
{
    public const TYPES = ['text', 'textarea', 'number', 'date', 'select', 'checkbox'];

    protected $fillable = ['queue_id', 'key', 'label', 'type', 'options', 'required', 'active', 'position'];

    protected $attributes = [
        'type' => 'text',
        'required' => false,
        'active' => true,
        'position' => 0,
    ];

    protected function casts(): array
    {
        return [
            'options' => 'array',
            'required' => 'boolean',
            'active' => 'boolean',
        ];
    }

    public function queue(): BelongsTo
    {
        return $this->belongsTo(Queue::class);
    }

    public function values(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(CustomFieldValue::class);
    }

    /**
     * Active fields that apply to a ticket in the given queue (global + inherited).
     *
     * @return Collection<int, CustomField>
     */
    public static function forQueue(?int $queueId): Collection
    {
        $queueIds = $queueId ? Queue::ancestorIdsOf($queueId) : [];

        return static::query()
            ->where('active', true)
            ->where(fn (Builder $q) => $q->whereNull('queue_id')->orWhereIn('queue_id', $queueIds))
            ->orderBy('position')
            ->orderBy('id')
            ->get();
    }

    /**
     * Validation rules for a submitted value.
     *
     * @return list<mixed>
     */
    public function rules(): array
    {
        $rules = [$this->required ? 'required' : 'nullable'];

        return [...$rules, ...match ($this->type) {
            'number' => ['numeric'],
            'date' => ['date_format:Y-m-d'],
            'select' => ['string', 'in:'.implode(',', array_map(fn ($o) => str_replace(',', '', (string) $o), (array) $this->options))],
            'checkbox' => ['boolean'],
            'textarea' => ['string', 'max:10000'],
            default => ['string', 'max:500'],
        }];
    }

    public function display(?string $value): string
    {
        return match ($this->type) {
            'checkbox' => $value ? __('tickets.yes') : __('tickets.no'),
            default => (string) $value,
        };
    }
}
