<?php

namespace App\Http\Controllers\Admin;

use App\Jobs\CallWebhook;
use App\Models\EventAction;
use App\Models\EventRule;
use App\Models\NotificationTemplate;
use App\Models\Queue;
use App\Models\Tag;
use App\Models\TicketStatus;
use App\Models\TicketType;
use App\Support\Placeholders;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * "When <trigger> and all conditions match, run the actions." Webhook
 * secrets are write-only: leaving the field empty keeps the stored one.
 */
class EventRuleController extends AdminController
{
    public const FIELDS = ['queue_id', 'subject', 'from', 'to', 'classification', 'source', 'status', 'type', 'priority', 'tags', 'sla_metric', 'changed', 'auto_submitted'];

    public const OPERATORS = ['equals', 'not_equals', 'contains', 'matches', 'in'];

    public function index(): View
    {
        return view('admin.events.index', [
            'rules' => EventRule::with('actions')->orderBy('trigger')->orderBy('position')->orderBy('id')->get(),
        ]);
    }

    public function create(): View
    {
        return $this->form(new EventRule(['trigger' => 'ticket_created']));
    }

    public function store(Request $request): RedirectResponse
    {
        $rule = DB::transaction(function () use ($request) {
            [$data, $actions] = $this->validated($request, null);
            $rule = EventRule::create($data);
            $this->saveActions($rule, $actions);

            return $rule;
        });
        $this->audit('event_rule.created', $rule, ['name' => $rule->name]);

        return $this->done('admin.event-rules.index', __('admin.saved'));
    }

    public function edit(EventRule $rule): View
    {
        return $this->form($rule->load('actions'));
    }

    public function update(Request $request, EventRule $rule): RedirectResponse
    {
        DB::transaction(function () use ($request, $rule) {
            [$data, $actions] = $this->validated($request, $rule);
            $rule->update($data);
            $this->saveActions($rule, $actions);
        });
        $this->audit('event_rule.updated', $rule, ['name' => $rule->name, 'actions' => $rule->actions()->pluck('type')->all()]);

        return $this->done('admin.event-rules.index', __('admin.saved'));
    }

    public function destroy(EventRule $rule): RedirectResponse
    {
        $rule->delete();
        $this->audit('event_rule.deleted', $rule, ['name' => $rule->name]);

        return $this->done('admin.event-rules.index', __('admin.deleted'));
    }

    private function form(EventRule $rule): View
    {
        return view('admin.events.form', [
            'rule' => $rule,
            // All statuses (an existing rule may use one that was switched off since).
            'statuses' => TicketStatus::orderBy('position')->get()->mapWithKeys(fn (TicketStatus $s) => [$s->id => $s->active ? $s->name : $s->name.' ('.__('admin.inactive').')']),
            'queues' => Queue::tree(),
            'tagNames' => Tag::namesFor(request()->user()),
            'templates' => NotificationTemplate::orderBy('name')->pluck('name', 'id'),
            'ticketTypes' => TicketType::choices(),
        ]);
    }

    /**
     * @return array{0: array<string, mixed>, 1: list<array{id: ?int, type: string, config: array<string, mixed>}>}
     */
    private function validated(Request $request, ?EventRule $rule): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'trigger' => ['required', Rule::in(EventRule::TRIGGERS)],
            'hours' => ['nullable', 'required_if:trigger,ticket_idle', 'integer', 'min:1', 'max:8760'],
            'active' => ['boolean'],
            'position' => ['required', 'integer', 'min:0', 'max:9999'],
            'conditions' => ['array', 'max:20'],
            'conditions.*.field' => ['nullable', Rule::in(self::FIELDS)],
            'conditions.*.operator' => ['nullable', Rule::in(self::OPERATORS)],
            'conditions.*.value' => ['nullable', 'string', 'max:255'],
            'actions' => ['array', 'max:10'],
            'actions.*.id' => ['nullable', 'integer'],
            'actions.*.type' => ['nullable', Rule::in(EventAction::TYPES)],
            'actions.*.template_id' => ['nullable', 'integer'],
        ]);

        $conditions = collect($request->input('conditions', []))
            ->filter(fn ($c) => filled($c['field'] ?? null))
            ->map(fn ($c) => ['field' => $c['field'], 'operator' => $c['operator'] ?? 'equals', 'value' => trim((string) ($c['value'] ?? ''))])
            ->values()
            ->all();

        $existing = $rule ? $rule->actions()->get()->keyBy('id') : collect();
        $actions = [];
        $errors = [];

        foreach ((array) $request->input('actions', []) as $i => $input) {
            $type = $input['type'] ?? null;
            if (! $type) {
                continue;
            }

            $id = isset($input['id']) ? (int) $input['id'] : null;
            $previous = $id ? (array) ($existing->get($id)?->config ?? []) : [];
            $value = fn (string $key) => trim((string) ($input[$key] ?? ''));

            $config = match ($type) {
                'send_mail' => (int) $value('template_id') > 0
                    ? ['to' => $value('to'), 'template_id' => (int) $value('template_id')]
                    : ['to' => $value('to'), 'subject' => $value('subject'), 'body' => (string) ($input['body'] ?? '')],
                'webhook' => ['url' => $value('url'), 'secret' => $value('secret') !== '' ? $value('secret') : ($previous['secret'] ?? null)]
                    + ($value('format') === 'custom'
                        ? ['format' => 'custom', 'content_type' => $value('content_type') === 'text' ? 'text' : 'json', 'body' => trim((string) ($input['webhook_body'] ?? ''))]
                        : ['format' => 'standard']),
                'set_status' => ['status_id' => (int) $value('status_id')],
                'set_queue' => ['queue_id' => (int) $value('queue_id')],
                'set_priority' => ['priority' => (int) $value('priority')],
                'set_type' => ['type_id' => (int) $value('type_id')],
                'add_tags', 'remove_tags' => ['tags' => Tag::parse($value('tags'))],
            };

            $problem = match ($type) {
                'send_mail' => match (true) {
                    $config['to'] === '' => 'send_mail_incomplete',
                    isset($config['template_id']) => NotificationTemplate::whereKey($config['template_id'])->doesntExist() ? 'pick_template' : null,
                    $config['subject'] === '' || trim($config['body']) === '' => 'send_mail_incomplete',
                    default => null,
                },
                'webhook' => match (true) {
                    ! $this->validWebhookUrl($config['url']) => 'webhook_url',
                    $config['format'] !== 'custom' => null,
                    $config['body'] === '' || mb_strlen($config['body']) > 20000 => 'webhook_body',
                    $config['content_type'] === 'json' && ! CallWebhook::isJson($this->sampleJson($config['body'])) => 'webhook_json',
                    default => null,
                },
                'set_status' => TicketStatus::whereKey($config['status_id'])->doesntExist() ? 'pick_status' : null,
                'set_queue' => Queue::whereKey($config['queue_id'])->doesntExist() ? 'pick_queue' : null,
                'set_priority' => $config['priority'] < 1 || $config['priority'] > 5 ? 'pick_priority' : null,
                'set_type' => TicketType::whereKey($config['type_id'])->doesntExist() ? 'pick_type' : null,
                'add_tags', 'remove_tags' => $config['tags'] === [] ? 'pick_tags' : null,
            };

            if ($problem) {
                $errors["actions.{$i}.type"] = __('admin.events.errors.'.$problem);
            } elseif ($type === 'send_mail' && $unknown = Placeholders::unknown(implode("\n", [$config['to'], $config['subject'] ?? '', $config['body'] ?? '']))) {
                $errors["actions.{$i}.type"] = __('admin.templates.unknown_placeholders', ['list' => collect($unknown)->map(fn ($p) => '{{'.$p.'}}')->join(', ')]);
            } elseif ($type === 'webhook' && ($unknown = array_diff(Placeholders::unknown($config['body'] ?? ''), ['event']))) {
                $errors["actions.{$i}.type"] = __('admin.templates.unknown_placeholders', ['list' => collect($unknown)->map(fn ($p) => '{{'.$p.'}}')->join(', ')]);
            }

            $actions[] = ['id' => $id && $existing->has($id) ? $id : null, 'type' => $type, 'config' => $config];
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return [[
            'name' => $data['name'],
            'trigger' => $data['trigger'],
            'active' => $request->boolean('active'),
            'position' => (int) $data['position'],
            'hours' => $data['trigger'] === 'ticket_idle' ? (int) $data['hours'] : null,
            'conditions' => $conditions,
        ], $actions];
    }

    /** The JSON template with every placeholder filled with a sample value, to check its syntax. */
    private function sampleJson(string $template): string
    {
        return (string) preg_replace('/\{\{\s*[a-z_.]+\s*\}\}/i', '1', $template);
    }

    private function validWebhookUrl(string $url): bool
    {
        $parts = parse_url($url);

        return filter_var($url, FILTER_VALIDATE_URL)
            && in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            && ! isset($parts['user'])
            && ! isset($parts['pass'])
            && mb_strlen($url) <= 2000;
    }

    /**
     * @param  list<array{id: ?int, type: string, config: array<string, mixed>}>  $actions
     */
    private function saveActions(EventRule $rule, array $actions): void
    {
        $keep = array_filter(array_column($actions, 'id'));
        $rule->actions()->whereNotIn('id', $keep)->delete();

        foreach ($actions as $position => $action) {
            $model = $action['id'] ? $rule->actions()->findOrFail($action['id']) : new EventAction(['event_rule_id' => $rule->id]);
            $model->fill(['type' => $action['type'], 'config' => $action['config'], 'position' => $position])->save();
        }
    }
}
