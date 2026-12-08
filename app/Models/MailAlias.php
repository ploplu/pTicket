<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MailAlias extends Model
{
    protected $fillable = ['mail_account_id', 'address', 'queue_id'];

    protected static function booted(): void
    {
        static::saving(fn (self $alias) => $alias->address = strtolower(trim($alias->address)));
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(MailAccount::class, 'mail_account_id');
    }

    public function queue(): BelongsTo
    {
        return $this->belongsTo(Queue::class);
    }
}
