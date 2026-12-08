<?php

namespace App\Models;

use App\Support\MailTemplates;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * A reusable notification mail (subject + plain text, with {{placeholders}}),
 * picked in the "Send a mail" action of event rules, as a queue's new-ticket
 * alert, as a queue's automatic answer to customers and for system mails
 * like the web form confirmation (MailTemplates). It is read when the
 * mail is sent, so editing it changes every rule and queue that uses it.
 */
class NotificationTemplate extends Model
{
    protected $fillable = ['name', 'subject', 'body'];

    /** Queues whose new-ticket alert uses this template. */
    public function alertQueues(): HasMany
    {
        return $this->hasMany(Queue::class, 'alert_template_id');
    }

    /**
     * The event rules whose send_mail actions use this template (action
     * configs are encrypted, so this is filtered in PHP).
     *
     * @return Collection<int, EventRule>
     */
    public function rules(): Collection
    {
        return self::usage()->get($this->id, collect());
    }

    /**
     * Template id => rules using it.
     *
     * @return Collection<int, Collection<int, EventRule>>
     */
    public static function usage(): Collection
    {
        return EventAction::query()->where('type', 'send_mail')->with('rule')->get()
            ->filter(fn (EventAction $a) => ! empty($a->config['template_id']) && $a->rule)
            ->groupBy(fn (EventAction $a) => (int) $a->config['template_id'])
            ->map(fn (Collection $actions) => $actions->pluck('rule')->unique('id')->values());
    }

    /**
     * The system mails (settings, see MailTemplates::SLOTS) that use this template.
     *
     * @return list<string>
     */
    public function slots(): array
    {
        return app(MailTemplates::class)->slotsOf($this);
    }

    /** Queues whose automatic answer to customers uses this template. */
    public function autoReplyQueues(): HasMany
    {
        return $this->hasMany(Queue::class, 'auto_reply_template_id');
    }

    /**
     * Template id => names of the queues using it, per queue setting.
     *
     * @return array{alert: Collection<int, Collection<int, string>>, auto_reply: Collection<int, Collection<int, string>>}
     */
    public static function queueUsage(): array
    {
        $queues = Queue::query()->orderBy('name')->get(['id', 'name', 'alert_template_id', 'auto_reply_template_id']);

        return [
            'alert' => $queues->whereNotNull('alert_template_id')->groupBy('alert_template_id')->map->pluck('name'),
            'auto_reply' => $queues->whereNotNull('auto_reply_template_id')->groupBy('auto_reply_template_id')->map->pluck('name'),
        ];
    }
}
