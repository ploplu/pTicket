<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * One step of the inbound pre-filter. Rules run in `position` order.
 *
 * match_all:  true = every condition must match, false = any one of them
 * conditions: list of {field, header?, type, pattern}
 *             field: recipient | sender | subject | header (header = the header's name)
 *             type:  exact | wildcard (* and ?) | contains, or not_* of these — always case-insensitive
 * actions:    list of {type: queue, queue_id} | {type: trash} | {type: classify, classification} | {type: tag, tags}
 */
class PrefilterRule extends Model
{
    public const FIELDS = ['recipient', 'sender', 'subject', 'header'];

    public const MATCH_TYPES = ['exact', 'wildcard', 'contains', 'not_exact', 'not_wildcard', 'not_contains'];

    public const ACTIONS = ['queue', 'trash', 'classify', 'tag'];

    protected $fillable = [
        'name',
        'position',
        'active',
        'mail_account_id',
        'match_all',
        'conditions',
        'actions',
        'stop_processing',
    ];

    protected $attributes = [
        'active' => true,
        'position' => 0,
        'match_all' => true,
        'stop_processing' => true,
    ];

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'match_all' => 'boolean',
            'stop_processing' => 'boolean',
            'conditions' => 'array',
            'actions' => 'array',
        ];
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

    /**
     * @return list<array<string, mixed>>
     */
    public function conditionList(): array
    {
        return array_values(array_filter((array) $this->conditions, 'is_array'));
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function actionList(): array
    {
        return array_values(array_filter((array) $this->actions, 'is_array'));
    }

    public static function isNegated(string $type): bool
    {
        return str_starts_with($type, 'not_');
    }

    /**
     * Whether one value matches a pattern, for the positive form of $type
     * (the caller handles not_*).
     */
    public static function valueMatches(string $type, string $pattern, string $value): bool
    {
        $value = mb_strtolower($value);
        $pattern = mb_strtolower($pattern);

        return match (preg_replace('/^not_/', '', $type)) {
            'wildcard' => (bool) preg_match('/^'.str_replace(['\*', '\?'], ['.*', '.'], preg_quote($pattern, '/')).'$/su', $value),
            'contains' => $pattern !== '' && str_contains($value, $pattern),
            default => $value === $pattern,
        };
    }
}
