<?php

namespace App\Models;

use App\Support\MailHtml;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One entry in a ticket's timeline: an inbound mail, an outbound answer,
 * a phone note or an internal note.
 */
class TicketArticle extends Model
{
    public const TYPES = ['inbound', 'outbound', 'note', 'phone'];

    protected $fillable = [
        'ticket_id',
        'type',
        'auto_reply',
        'author_id',
        'from',
        'to',
        'cc',
        'bcc',
        'subject',
        'is_html',
        'body_html',
        'body_text',
        'message_id',
        'in_reply_to',
        'headers',
        'send_status',
        'send_error',
        'sent_at',
    ];

    protected function casts(): array
    {
        return [
            'is_html' => 'boolean',
            'auto_reply' => 'boolean',
            'headers' => 'array',
            'sent_at' => 'datetime',
        ];
    }

    /** Article types customers never see: internal notes and the agent's phone-call notes. */
    public const INTERNAL_TYPES = ['note', 'phone'];

    public function isInternal(): bool
    {
        return in_array($this->type, self::INTERNAL_TYPES, true);
    }

    /**
     * Whether the HTML body shows images from other websites, which the mail
     * view blocks until the reader asks for them. Inline attachments (cid:) don't count.
     */
    public function hasRemoteImages(): bool
    {
        if (! $this->is_html || ! $this->body_html) {
            return false;
        }

        preg_match_all('/<img\b[^>]*?\bsrc\s*=\s*["\']?\s*(https?:\/\/[^"\'\s>]+)/i', $this->body_html, $m);

        foreach ($m[1] as $src) {
            if (! str_starts_with(strtolower($src), MailHtml::CID_PREFIX)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    public static function splitAddresses(?string $list): array
    {
        return array_values(array_filter(array_map(
            fn ($part) => strtolower(trim(preg_match('/<([^>]+)>/', $part, $m) ? $m[1] : $part)),
            preg_split('/[,;]/', (string) $list) ?: [],
        )));
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(Attachment::class);
    }
}
