<?php

namespace App\Models;

use App\Enums\UserClassification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One step of the inbound pre-filter. Rules run in `position` order.
 *
 * match_field: recipient | sender | subject | header (header_name required)
 * match_type:  exact | wildcard (* and ?) | contains — always case-insensitive
 * action:      queue (target_queue_id) | trash | classify (classification) | tag (tags only)
 * tags:        optional tag names added to the mail's ticket, whatever the action
 */
class PrefilterRule extends Model
{
    public const FIELDS = ['recipient', 'sender', 'subject', 'header'];

    public const MATCH_TYPES = ['exact', 'wildcard', 'contains'];

    public const ACTIONS = ['queue', 'trash', 'classify', 'tag'];

    protected $fillable = [
        'name',
        'position',
        'active',
        'mail_account_id',
        'match_field',
        'header_name',
        'match_type',
        'pattern',
        'action',
        'target_queue_id',
        'classification',
        'tags',
        'stop_processing',
    ];

    protected $attributes = [
        'active' => true,
        'position' => 0,
        'match_type' => 'exact',
        'stop_processing' => true,
    ];

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'stop_processing' => 'boolean',
            'classification' => UserClassification::class,
            'tags' => 'array',
        ];
    }

    public function targetQueue(): BelongsTo
    {
        return $this->belongsTo(Queue::class, 'target_queue_id');
    }

    /**
     * Active rules for an account (its own and the global ones), in order.
     */
    public function scopeForAccount(Builder $query, ?int $accountId): Builder
    {
        return $query->where('active', true)
            ->where(fn ($q) => $q->whereNull('mail_account_id')->orWhere('mail_account_id', $accountId))
            ->orderBy('position')
            ->orderBy('id');
    }

    public function matches(string $value): bool
    {
        $value = mb_strtolower($value);
        $pattern = mb_strtolower($this->pattern);

        return match ($this->match_type) {
            'wildcard' => (bool) preg_match('/^'.str_replace(['\*', '\?'], ['.*', '.'], preg_quote($pattern, '/')).'$/su', $value),
            'contains' => $pattern !== '' && str_contains($value, $pattern),
            default => $value === $pattern,
        };
    }
}
