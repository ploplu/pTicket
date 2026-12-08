<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Service level agreement: how many hours a ticket may wait for the first
 * answer, between two answers, and until it is solved (null = not measured).
 * Queues set the default; a ticket can get another one by hand.
 */
class Sla extends Model
{
    public const METRICS = ['first_response', 'update', 'solution'];

    protected $fillable = ['name', 'first_response_hours', 'update_hours', 'solution_hours', 'calendar_id', 'comment', 'active'];

    protected $attributes = [
        'first_response_hours' => null,
        'update_hours' => null,
        'solution_hours' => null,
        'calendar_id' => null,
        'comment' => null,
        'active' => true,
    ];

    protected function casts(): array
    {
        return [
            'first_response_hours' => 'integer',
            'update_hours' => 'integer',
            'solution_hours' => 'integer',
            'active' => 'boolean',
        ];
    }

    public function hours(string $metric): ?int
    {
        return $this->{$metric.'_hours'};
    }

    /** Business hours the clocks run in (null: around the clock). */
    public function calendar(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Calendar::class);
    }

    public function queues(): HasMany
    {
        return $this->hasMany(Queue::class);
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }
}
