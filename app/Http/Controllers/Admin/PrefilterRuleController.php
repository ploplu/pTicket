<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserClassification;
use App\Mail\Inbound\MessageParser;
use App\Mail\Inbound\Prefilter;
use App\Models\MailAccount;
use App\Models\PrefilterRule;
use App\Models\Queue;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class PrefilterRuleController extends AdminController
{
    public function index(): View
    {
        return view('admin.prefilter.index', [
            'rules' => PrefilterRule::orderBy('position')->orderBy('id')->get(),
            'accounts' => MailAccount::orderBy('name')->pluck('name', 'id'),
            'queueNames' => Queue::pluck('name', 'id'),
        ]);
    }

    public function create(): View
    {
        return $this->form(new PrefilterRule);
    }

    public function store(Request $request): RedirectResponse
    {
        $rule = new PrefilterRule($this->validated($request));
        $rule->position = (int) PrefilterRule::max('position') + 1;
        $rule->save();
        $this->audit('prefilter.created', $rule, ['name' => $rule->name]);

        return $this->done('admin.prefilter.index', __('admin.saved'));
    }

    public function edit(PrefilterRule $rule): View
    {
        return $this->form($rule);
    }

    public function update(Request $request, PrefilterRule $rule): RedirectResponse
    {
        $rule->update($this->validated($request));
        $this->audit('prefilter.updated', $rule, ['name' => $rule->name]);

        return $this->done('admin.prefilter.index', __('admin.saved'));
    }

    public function destroy(PrefilterRule $rule): RedirectResponse
    {
        $rule->delete();
        $this->audit('prefilter.deleted', $rule, ['name' => $rule->name]);

        return $this->done('admin.prefilter.index', __('admin.deleted'));
    }

    /**
     * Moves a rule one step up or down; positions are renumbered 1..n.
     */
    /**
     * Moves a rule one step (`direction` up|down, the arrow buttons) or in front
     * of another rule (`before_id`, null = to the end; drag and drop).
     */
    public function move(Request $request, PrefilterRule $rule): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'direction' => ['required_without:dropped', 'in:up,down'],
            'dropped' => ['boolean'],
            'before_id' => ['nullable', 'integer', 'exists:prefilter_rules,id'],
        ]);

        DB::transaction(function () use ($rule, $data) {
            $ids = PrefilterRule::orderBy('position')->orderBy('id')->pluck('id')->all();
            $index = array_search($rule->id, $ids, true);

            if (! empty($data['dropped'])) {
                array_splice($ids, $index, 1);
                $before = isset($data['before_id']) ? array_search((int) $data['before_id'], $ids, true) : false;
                array_splice($ids, $before === false ? count($ids) : $before, 0, [$rule->id]);
            } else {
                $swap = $data['direction'] === 'up' ? $index - 1 : $index + 1;

                if ($index !== false && isset($ids[$swap])) {
                    [$ids[$index], $ids[$swap]] = [$ids[$swap], $ids[$index]];
                }
            }

            foreach ($ids as $position => $id) {
                PrefilterRule::whereKey($id)->update(['position' => $position + 1]);
            }
        });

        $this->audit('prefilter.moved', $rule, array_intersect_key($data, array_flip(['direction', 'before_id'])));

        return $request->expectsJson() ? response()->json(['ok' => true]) : back();
    }

    /**
     * Dry run: shows what the pre-filter would do with a pasted message.
     * Nothing is stored and no sender account is created.
     */
    public function test(Request $request, MessageParser $parser, Prefilter $prefilter): View
    {
        $result = null;

        if ($request->isMethod('post')) {
            $data = $request->validate([
                'mail_account_id' => ['required', 'integer', 'exists:mail_accounts,id'],
                'raw' => ['required', 'string', 'max:1048576'],
            ]);

            $account = MailAccount::findOrFail($data['mail_account_id']);

            try {
                // A pasted message often lacks the header/body separator line.
                $raw = str_contains($data['raw'], "\n\n") || str_contains($data['raw'], "\r\n\r\n") ? $data['raw'] : $data['raw']."\r\n\r\n";
                $message = $parser->fromRaw(str_replace(["\r\n", "\n"], ["\n", "\r\n"], $raw));
                $sender = User::where('email', strtolower($message->fromEmail))->first();
                $decision = $prefilter->decide($account, $message, $sender);

                $result = [
                    'from' => $message->fromEmail,
                    'recipients' => $message->recipients(),
                    'subject' => $message->subject,
                    'known_sender' => $sender !== null,
                    'decision' => $decision,
                    'queue' => $decision->queueId ? Queue::find($decision->queueId)?->name : null,
                ];
            } catch (Throwable $e) {
                $result = ['error' => $e->getMessage()];
            }
        }

        return view('admin.prefilter.test', [
            'accounts' => MailAccount::orderBy('name')->pluck('name', 'id'),
            'result' => $result,
        ]);
    }

    private function form(PrefilterRule $rule): View
    {
        return view('admin.prefilter.form', [
            'rule' => $rule,
            'queues' => Queue::tree(),
            'accounts' => MailAccount::orderBy('name')->pluck('name', 'id'),
            'tagNames' => Tag::namesFor(request()->user()),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'active' => ['boolean'],
            'mail_account_id' => ['nullable', 'integer', 'exists:mail_accounts,id'],
            'match' => ['nullable', 'in:all,any'],
            'conditions' => ['array', 'max:20'],
            'conditions.*.field' => ['nullable', Rule::in(PrefilterRule::FIELDS)],
            'conditions.*.type' => ['nullable', Rule::in(PrefilterRule::MATCH_TYPES)],
            'conditions.*.header' => ['nullable', 'string', 'max:100'],
            'conditions.*.pattern' => ['nullable', 'string', 'max:255'],
            'route' => ['nullable', 'in:queue,trash'],
            'queue_id' => ['nullable', 'required_if:route,queue', 'integer', 'exists:queues,id'],
            'classification' => ['nullable', Rule::enum(UserClassification::class)],
            'tags' => ['nullable', 'string', 'max:2000'],
            'stop_processing' => ['boolean'],
        ]);

        $errors = [];
        $conditions = [];

        foreach ((array) $request->input('conditions', []) as $i => $input) {
            $field = $input['field'] ?? null;
            if (! $field) {
                continue;
            }

            $condition = ['field' => $field, 'type' => $input['type'] ?? 'exact', 'pattern' => (string) ($input['pattern'] ?? '')];

            if ($field === 'header') {
                $header = trim((string) ($input['header'] ?? ''));
                if (! preg_match('/^[A-Za-z0-9-]+$/', $header)) {
                    $errors["conditions.{$i}.header"] = __('admin.prefilter.errors.header');
                }
                $condition = ['field' => 'header', 'header' => $header] + $condition;
            }

            if (trim($condition['pattern']) === '') {
                $errors["conditions.{$i}.pattern"] = __('admin.prefilter.errors.pattern');
            }

            $conditions[] = $condition;
        }

        if (! $conditions && ! $errors) {
            $errors['conditions'] = __('admin.prefilter.errors.no_conditions');
        }

        // One slot per kind: a rule routes at most once and classifies at most once.
        $actions = [];

        if (($data['route'] ?? null) === 'queue') {
            $actions[] = ['type' => 'queue', 'queue_id' => (int) $data['queue_id']];
        } elseif (($data['route'] ?? null) === 'trash') {
            $actions[] = ['type' => 'trash'];
        }

        if (filled($data['classification'] ?? null)) {
            $actions[] = ['type' => 'classify', 'classification' => $data['classification']];
        }

        if ($tags = Tag::parse($data['tags'] ?? null)) {
            $actions[] = ['type' => 'tag', 'tags' => $tags];
        }

        if (! $actions) {
            $errors['actions'] = __('admin.prefilter.errors.no_actions');
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return [
            'name' => $data['name'],
            'active' => $request->boolean('active'),
            'mail_account_id' => $data['mail_account_id'] ?? null,
            'match_all' => ($data['match'] ?? 'all') === 'all',
            'conditions' => $conditions,
            'actions' => $actions,
            'stop_processing' => $request->boolean('stop_processing'),
        ];
    }
}
