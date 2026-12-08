<?php

namespace App\Http\Controllers\Admin;

use App\Models\Group;
use App\Models\MailAccount;
use App\Models\NotificationTemplate;
use App\Models\Queue;
use App\Models\Sla;
use App\Models\Signature;
use App\Models\Ticket;
use App\Support\MailHeaders;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class QueueController extends AdminController
{
    public function index(): View
    {
        $counts = Ticket::query()->selectRaw('queue_id, count(*) as total')->groupBy('queue_id')->pluck('total', 'queue_id');

        $queues = Queue::tree();
        (new EloquentCollection($queues->all()))->load(['groups', 'signature', 'sendMailAccount']);
        $children = $queues->groupBy(fn (Queue $q) => (int) $q->parent_id);

        // Tickets in each queue plus all of its sub-queues (children come after their parent in tree order).
        $totals = [];
        foreach ($queues->reverse() as $queue) {
            $totals[$queue->id] = (int) ($counts[$queue->id] ?? 0)
                + $children->get($queue->id, collect())->sum(fn (Queue $child) => $totals[$child->id]);
        }

        // Groups reach every sub-queue: list what each queue gets from its ancestors.
        $byId = $queues->keyBy('id');
        $inherited = [];
        foreach ($queues as $queue) {
            $parent = $byId->get((int) $queue->parent_id);
            $inherited[$queue->id] = $parent
                ? array_merge($inherited[$parent->id] ?? [], $parent->groups->map(fn ($g) => ['group' => $g, 'from' => $parent])->all())
                : [];
        }

        return view('admin.queues.index', [
            'children' => $children,
            'counts' => $counts,
            'totals' => $totals,
            'inherited' => $inherited,
            'stats' => [
                'queues' => $queues->count(),
                'top' => $children->get(0, collect())->count(),
                'levels' => $queues->max('depth') + 1,
            ],
        ]);
    }

    public function create(Request $request): View
    {
        $parent = Queue::find($request->integer('parent'));

        return $this->form(new Queue(['position' => Queue::max('position') + 1, 'parent_id' => $parent?->id]));
    }

    public function store(Request $request): RedirectResponse
    {
        $queue = DB::transaction(function () use ($request) {
            $queue = Queue::create($this->validated($request, null));
            $queue->groups()->sync($this->groups($request));

            return $queue;
        });
        $this->audit('queue.created', $queue, ['name' => $queue->name]);

        return $this->done('admin.queues.index', __('admin.saved'));
    }

    public function edit(Queue $queue): View
    {
        return $this->form($queue->load('groups'));
    }

    /**
     * Drag and drop in the tree: put the queue under `parent_id` (null = top
     * level), in front of the sibling `before_id` (null = at the end).
     */
    public function move(Request $request, Queue $queue): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'parent_id' => ['nullable', 'integer', Rule::exists('queues', 'id')],
            'before_id' => ['nullable', 'integer', Rule::exists('queues', 'id')],
        ]);
        $parentId = $data['parent_id'] ?? null;
        $beforeId = $data['before_id'] ?? null;

        if ($parentId !== null && in_array((int) $parentId, Queue::withDescendantIds([$queue->id]), true)) {
            return $this->moveFailed($request, __('admin.queues.parent_cycle'));
        }

        DB::transaction(function () use ($queue, $parentId, $beforeId) {
            $siblings = Queue::query()
                ->where('parent_id', $parentId)
                ->whereKeyNot($queue->id)
                ->orderBy('position')->orderBy('name')
                ->pluck('id')->all();

            $index = $beforeId !== null ? array_search((int) $beforeId, $siblings, true) : false;
            array_splice($siblings, $index === false ? count($siblings) : $index, 0, [$queue->id]);

            $queue->forceFill(['parent_id' => $parentId])->save();
            foreach ($siblings as $position => $id) {
                Queue::whereKey($id)->update(['position' => $position + 1]);
            }
        });

        $this->audit('queue.moved', $queue, ['parent_id' => $parentId, 'before_id' => $beforeId]);

        return $request->expectsJson()
            ? response()->json(['ok' => true])
            : $this->done('admin.queues.index', __('admin.queues.moved', ['name' => $queue->name]));
    }

    private function moveFailed(Request $request, string $message): JsonResponse|RedirectResponse
    {
        return $request->expectsJson()
            ? response()->json(['message' => $message], 422)
            : redirect()->route('admin.queues.index')->withErrors(['queue' => $message]);
    }

    public function update(Request $request, Queue $queue): RedirectResponse
    {
        DB::transaction(function () use ($request, $queue) {
            $queue->update($this->validated($request, $queue));
            $queue->groups()->sync($this->groups($request));

            // Unsolved tickets that follow the queue's SLA get the new one.
            if ($queue->wasChanged('sla_id')) {
                Ticket::where('queue_id', $queue->id)->where('sla_manual', false)
                    ->whereHas('status', fn ($q) => $q->whereIn('state', ['new', 'open', 'paused']))
                    ->update(['sla_id' => $queue->sla_id]);
            }
        });
        $this->audit('queue.updated', $queue, ['name' => $queue->name, 'parent_id' => $queue->parent_id]);

        return $this->done('admin.queues.index', __('admin.saved'));
    }

    /**
     * Only empty queues can be deleted; child queues move up one level.
     */
    public function destroy(Queue $queue, Settings $settings): RedirectResponse
    {
        if (Ticket::where('queue_id', $queue->id)->exists()) {
            return back()->withErrors(['queue' => __('admin.queues.has_tickets', ['name' => $queue->name])]);
        }

        if (Queue::count() === 1) {
            return back()->withErrors(['queue' => __('admin.queues.last_queue')]);
        }

        DB::transaction(function () use ($queue, $settings) {
            Queue::where('parent_id', $queue->id)->update(['parent_id' => $queue->parent_id]);
            MailAccount::where('default_queue_id', $queue->id)->update(['default_queue_id' => null]);

            foreach (['default_queue_id', 'prefilter_spam_target', 'prefilter_newsletter_target'] as $key) {
                if ((string) $settings->get($key) === (string) $queue->id) {
                    $settings->set($key, $key === 'default_queue_id' ? null : 'default');
                }
            }

            $queue->delete();
        });

        $this->audit('queue.deleted', $queue, ['name' => $queue->name]);

        return $this->done('admin.queues.index', __('admin.deleted'));
    }

    private function form(Queue $queue): View
    {
        // A queue cannot become a child of itself or of one of its descendants.
        $excluded = $queue->exists ? Queue::withDescendantIds([$queue->id]) : [];

        $tree = Queue::tree();
        $byId = $tree->keyBy('id');

        // Path from the top level down to (but excluding) this queue.
        $path = [];
        for ($id = (int) $queue->parent_id; $id && ($ancestor = $byId->get($id)); $id = (int) $ancestor->parent_id) {
            array_unshift($path, $ancestor);
        }

        return view('admin.queues.form', [
            'queue' => $queue,
            'path' => $path,
            // Headers this queue gets from its parent queues (its own ones replace those with the same name).
            'inheritedHeaders' => $path ? end($path)->effectiveMailHeaders() : [],
            'subQueues' => $queue->exists ? $tree->where('parent_id', $queue->id)->values() : collect(),
            'parents' => Queue::tree()->reject(fn ($q) => in_array($q->id, $excluded, true)),
            'signatures' => Signature::orderBy('name')->pluck('name', 'id'),
            'templates' => NotificationTemplate::orderBy('name')->pluck('name', 'id'),
            'slas' => Sla::where('active', true)->orWhere('id', $queue->sla_id)->orderBy('name')->pluck('name', 'id'),
            'accounts' => MailAccount::orderBy('name')->get(),
            'groups' => Group::orderBy('name')->get(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Queue $queue): array
    {
        $excluded = $queue ? Queue::withDescendantIds([$queue->id]) : [];

        $request->validate([
            'groups' => ['array'],
            'groups.*' => ['integer', 'exists:groups,id'],
            'alerts' => ['array'],
            'alerts.*' => ['integer'],
        ]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'icon' => ['nullable', 'string', 'max:8'],
            'parent_id' => ['nullable', 'integer', 'exists:queues,id', Rule::notIn($excluded)],
            'signature_id' => ['nullable', 'integer', 'exists:signatures,id'],
            'send_mail_account_id' => ['nullable', 'integer', 'exists:mail_accounts,id'],
            'alert_on_new' => ['boolean'],
            'alert_template_id' => ['nullable', 'integer', 'exists:notification_templates,id'],
            'auto_reply_template_id' => ['nullable', 'integer', 'exists:notification_templates,id'],
            'sla_id' => ['nullable', 'integer', 'exists:slas,id'],
            'description' => ['nullable', 'string', 'max:1000'],
            'portal_enabled' => ['boolean'],
            'position' => ['required', 'integer', 'min:0', 'max:9999'],
            'mail_headers' => ['nullable', 'string', 'max:20000'],
        ], ['parent_id.not_in' => __('admin.queues.parent_cycle')]);

        $data['description'] = filled($data['description'] ?? null) ? trim($data['description']) : null;

        [$headers, $errors] = MailHeaders::parse($data['mail_headers'] ?? null);
        if ($errors) {
            throw ValidationException::withMessages(['mail_headers' => $errors]);
        }
        $data['mail_headers'] = $headers ?: null;

        return $data + ['alert_on_new' => false, 'portal_enabled' => false];
    }

    /**
     * @return array<int, array{receives_alerts: bool}>
     */
    private function groups(Request $request): array
    {
        $alerts = array_map('intval', (array) $request->input('alerts', []));

        return collect((array) $request->input('groups', []))
            ->mapWithKeys(fn ($id) => [(int) $id => ['receives_alerts' => in_array((int) $id, $alerts, true)]])
            ->all();
    }
}
