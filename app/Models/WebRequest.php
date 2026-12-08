<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A request from the public form, waiting for the sender to confirm their
 * address (see App\Tickets\WebForm). Holds the token hash, never the token.
 */
class WebRequest extends Model
{
    protected $fillable = ['token_hash', 'name', 'email', 'queue_id', 'locale', 'subject', 'body', 'ip', 'expires_at'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime'];
    }

    public function queue(): BelongsTo
    {
        return $this->belongsTo(Queue::class);
    }
}
