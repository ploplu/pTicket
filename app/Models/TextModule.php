<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A canned reply agents insert into answers and notes (picker or "::keyword").
 * The body is plain text with {{placeholders}}, filled in for the ticket and
 * the agent writing. With a queue it is offered there and in its sub-queues.
 */
class TextModule extends Model
{
    protected $fillable = ['name', 'keyword', 'body', 'queue_id', 'active'];

    protected $attributes = [
        'queue_id' => null,
        'active' => true,
    ];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function queue(): BelongsTo
    {
        return $this->belongsTo(Queue::class);
    }

    /**
     * The modules offered on a ticket in this queue.
     *
     * @return Collection<int, self>
     */
    public static function forQueue(?int $queueId): Collection
    {
        $modules = static::where('active', true)->orderBy('name')->get();

        return $modules->filter(fn (self $m) => $m->queue_id === null
            || ($queueId && in_array($queueId, Queue::withDescendantIds([$m->queue_id]), true)))->values();
    }
}
