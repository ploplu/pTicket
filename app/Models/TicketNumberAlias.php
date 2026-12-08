<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An earlier number of a ticket, kept when the number format changes.
 */
class TicketNumberAlias extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['ticket_id', 'number'];

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }
}
