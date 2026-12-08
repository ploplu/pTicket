<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One audit entry. Entries are only ever added (see App\Support\Audit).
 */
class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'user_name', 'action', 'subject_type', 'subject_id', 'subject_label', 'context', 'ip'];

    protected function casts(): array
    {
        return ['context' => 'array'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The context as readable text, one value per key.
     *
     * @return array<string, string>
     */
    public function details(): array
    {
        return array_map(fn ($value) => match (true) {
            $value === null, $value === '', $value === [] => '—',
            is_bool($value) => $value ? 'yes' : 'no',
            is_scalar($value) => (string) $value,
            default => json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        }, (array) $this->context);
    }

    /**
     * The part of the action before the first dot: "auth", "staff", "role", …
     */
    public function area(): string
    {
        return strtok($this->action, '.') ?: $this->action;
    }
}
