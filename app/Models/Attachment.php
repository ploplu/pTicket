<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class Attachment extends Model
{
    protected $fillable = ['ticket_article_id', 'filename', 'mime', 'size', 'path', 'content_id'];

    protected static function booted(): void
    {
        static::deleted(fn (self $attachment) => Storage::disk('local')->delete($attachment->path));
    }

    public function article(): BelongsTo
    {
        return $this->belongsTo(TicketArticle::class, 'ticket_article_id');
    }
}
