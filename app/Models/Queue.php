<?php

namespace App\Models;

use App\Support\Translations;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class Queue extends Model
{
    protected $fillable = [
        'parent_id',
        'name',
        'description',
        'icon',
        'signature_id',
        'send_mail_account_id',
        'mail_headers',
        'alert_on_new',
        'alert_template_id',
        'auto_reply_template_id',
        'sla_id',
        'portal_enabled',
        'active',
        'position',
    ];

    protected function casts(): array
    {
        return [
            'alert_on_new' => 'boolean',
            'portal_enabled' => 'boolean',
            'mail_headers' => 'array',
            'active' => 'boolean',
        ];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** Name shown to customers, translated in Administration → Languages. */
    public function portalName(): string
    {
        return (string) app(Translations::class)->content('queue', $this->id, 'name', $this->name);
    }

    public function portalDescription(): ?string
    {
        return app(Translations::class)->content('queue', $this->id, 'description', $this->description);
    }

    /**
     * Queues offered as topics on the public request form, in tree order.
     *
     * @return Collection<int, Queue>
     */
    public static function forPortal(): Collection
    {
        return static::tree()->filter(fn (Queue $queue) => $queue->portal_enabled)->values();
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('position');
    }

    public function signature(): BelongsTo
    {
        return $this->belongsTo(Signature::class);
    }

    /** The SLA new tickets in this queue get. */
    public function sla(): BelongsTo
    {
        return $this->belongsTo(Sla::class);
    }

    /** The notification template of the new-ticket alert (null: the built-in text). */
    public function alertTemplate(): BelongsTo
    {
        return $this->belongsTo(NotificationTemplate::class, 'alert_template_id');
    }

    /** The notification template of the automatic answer to customers (null: none is sent). */
    public function autoReplyTemplate(): BelongsTo
    {
        return $this->belongsTo(NotificationTemplate::class, 'auto_reply_template_id');
    }

    public function sendMailAccount(): BelongsTo
    {
        return $this->belongsTo(MailAccount::class, 'send_mail_account_id');
    }

    public function groups(): BelongsToMany
    {
        return $this->belongsToMany(Group::class)->withPivot('receives_alerts');
    }

    /**
     * Active staff who work in this queue: members of groups mapped to it or to a parent queue.
     *
     * @return EloquentCollection<int, User>
     */
    public function team(): EloquentCollection
    {
        $groupIds = DB::table('group_queue')
            ->whereIn('queue_id', static::ancestorIdsOf($this->id))
            ->pluck('group_id');

        return User::query()
            ->whereIn('type', ['admin', 'operator'])
            ->where('is_active', true)
            ->whereHas('groups', fn ($q) => $q->whereIn('groups.id', $groupIds))
            ->orderBy('name')
            ->get();
    }

    /**
     * The mail headers this queue sends: those of its ancestors (top-level
     * first) and its own. A header set lower down replaces one with the same
     * name (case-insensitive) set higher up.
     *
     * @return list<array{name: string, value: string, queue: string}>
     */
    public function effectiveMailHeaders(): array
    {
        $ids = static::ancestorIdsOf($this->id);
        $queues = static::query()->whereIn('id', $ids)->get(['id', 'name', 'mail_headers'])->keyBy('id');
        $headers = [];

        foreach (array_reverse($ids) as $id) {
            foreach ($queues[$id]?->mail_headers ?? [] as $header) {
                $headers[strtolower($header['name'])] = $header + ['queue' => $queues[$id]->name];
            }
        }

        return array_values($headers);
    }

    /**
     * The queue itself followed by its parent, grandparent, ...
     *
     * @return list<int>
     */
    public static function ancestorIdsOf(int $id): array
    {
        $parents = static::query()->pluck('parent_id', 'id');
        $result = [];

        while ($id && ! in_array($id, $result, true)) {
            $result[] = $id;
            $id = (int) ($parents[$id] ?? 0);
        }

        return $result;
    }

    /**
     * The given queue ids plus all of their child queues, at any depth.
     *
     * @param  array<int>  $ids
     * @return list<int>
     */
    public static function withDescendantIds(array $ids): array
    {
        $childrenOf = static::query()->whereNotNull('parent_id')->get(['id', 'parent_id'])->groupBy('parent_id');

        $result = [];
        $pending = array_values($ids);

        while ($pending) {
            $id = array_pop($pending);

            if (isset($result[$id])) {
                continue;
            }

            $result[$id] = true;

            foreach ($childrenOf->get($id, []) as $child) {
                $pending[] = $child->id;
            }
        }

        return array_keys($result);
    }

    /**
     * Queues as a flat list in tree order, each with a `depth` attribute.
     *
     * @param  list<int>|null  $onlyIds  restrict to these queues
     * @return Collection<int, Queue>
     */
    public static function tree(?array $onlyIds = null): Collection
    {
        $all = static::query()->orderBy('position')->orderBy('name')->get();
        $byParent = $all->groupBy(fn ($q) => (int) $q->parent_id);
        $visible = $onlyIds === null ? null : array_flip($onlyIds);
        $result = collect();

        $walk = function (int $parentId, int $depth) use (&$walk, $byParent, $visible, $result) {
            foreach ($byParent->get($parentId, []) as $queue) {
                $shown = $visible === null || isset($visible[$queue->id]);

                if ($shown) {
                    $queue->setAttribute('depth', $depth);
                    $result->push($queue);
                }

                $walk($queue->id, $shown ? $depth + 1 : $depth);
            }
        };
        $walk(0, 0);

        return $result;
    }
}
