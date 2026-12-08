<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * type: send_mail {to, subject, body} or {to, template_id} | webhook {url, secret} |
 *       set_status {status_id} | set_queue {queue_id} | set_priority {priority} | set_type {type_id} |
 *       add_tags {tags} | remove_tags {tags}
 */
class EventAction extends Model
{
    public const TYPES = ['send_mail', 'webhook', 'set_status', 'set_queue', 'set_priority', 'set_type', 'add_tags', 'remove_tags'];

    protected $fillable = ['event_rule_id', 'type', 'config', 'position'];

    protected function casts(): array
    {
        return ['config' => 'encrypted:array'];
    }

    public function rule(): BelongsTo
    {
        return $this->belongsTo(EventRule::class, 'event_rule_id');
    }
}
