<?php

namespace App\Events\Rules;

use App\Enums\UserClassification;
use App\Jobs\CallWebhook;
use App\Mail\RuleMail;
use App\Models\EventAction;
use App\Models\EventRule;
use App\Models\NotificationTemplate;
use App\Models\Queue;
use App\Models\Ticket;
use App\Models\TicketArticle;
use App\Models\TicketStatus;
use App\Models\TicketType;
use App\Support\MailHeaders;
use App\Support\Placeholders;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Runs the admin-defined event rules for a trigger.
 *
 * Condition: {field, operator, value}
 *   field:    queue_id | subject | from | to | classification | source | status | type | tags | auto_submitted
 *             (+ sla_metric for the SLA triggers, changed for ticket_updated / ticket_trashed)
 *   operator: equals | not_equals | contains | matches (wildcard * ?) | in (comma list)
 * All conditions of a rule must match. Comparison ignores case.
 */
class EventRuleEngine
{
    public function __construct(
        private readonly Placeholders $placeholders,
        private readonly MailHeaders $mailHeaders,
    ) {}

    /**
     * @param  array<string, list<string>>  $extra  more condition values, e.g. sla_metric for the SLA triggers
     * @param  EventRule|null  $only  run just this rule (time-based rules are checked one by one)
     */
    public function run(string $trigger, Ticket $ticket, ?TicketArticle $article = null, bool $autoSubmitted = false, array $extra = [], ?EventRule $only = null): void
    {
        $rules = $only ? collect([$only->loadMissing('actions')]) : EventRule::query()
            ->where('trigger', $trigger)
            ->where('active', true)
            ->orderBy('position')
            ->orderBy('id')
            ->with('actions')
            ->get();

        foreach ($rules as $rule) {
            $context = $extra + $this->context($ticket, $article, $autoSubmitted);

            if (! $this->conditionsMatch((array) $rule->conditions, $context)) {
                continue;
            }

            foreach ($rule->actions as $action) {
                try {
                    $this->execute($action, $trigger, $ticket, $article, $context);
                } catch (Throwable $e) {
                    Log::error('Event rule action failed.', ['rule' => $rule->id, 'action' => $action->id, 'error' => $e->getMessage()]);
                }
            }
        }
    }

    /**
     * @param  list<array{field?: string, operator?: string, value?: mixed}>  $conditions
     * @param  array<string, list<string>>  $context
     */
    public function conditionsMatch(array $conditions, array $context): bool
    {
        foreach ($conditions as $condition) {
            $values = $context[$condition['field'] ?? ''] ?? null;

            if ($values === null || ! $this->conditionMatches($condition['operator'] ?? 'equals', $values, (string) ($condition['value'] ?? ''))) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  list<string>  $values
     */
    private function conditionMatches(string $operator, array $values, string $expected): bool
    {
        $expected = mb_strtolower(trim($expected));
        $values = array_map(fn ($v) => mb_strtolower(trim($v)), $values);

        return match ($operator) {
            'not_equals' => ! in_array($expected, $values, true),
            'contains' => $expected !== '' && collect($values)->contains(fn ($v) => str_contains($v, $expected)),
            'matches' => collect($values)->contains(fn ($v) => (bool) preg_match(
                '/^'.str_replace(['\*', '\?'], ['.*', '.'], preg_quote($expected, '/')).'$/su', $v,
            )),
            'in' => array_intersect($values, array_map('trim', explode(',', $expected))) !== [],
            default => in_array($expected, $values, true),
        };
    }

    /**
     * @return array<string, list<string>>
     */
    private function context(Ticket $ticket, ?TicketArticle $article, bool $autoSubmitted): array
    {
        $ticket->loadMissing(['status', 'customer', 'type']);
        $to = $article ? preg_split('/\s*,\s*/', (string) $article->to.','.(string) $article->cc, -1, PREG_SPLIT_NO_EMPTY) : [];

        return [
            'queue_id' => [(string) $ticket->queue_id],
            'subject' => [(string) $ticket->subject],
            'from' => [(string) ($ticket->customer?->email ?? '')],
            'to' => array_map(fn ($a) => preg_match('/<([^>]+)>/', $a, $m) ? $m[1] : $a, $to),
            'classification' => [(string) $ticket->customer?->classification?->value],
            'source' => [(string) $ticket->source],
            'status' => [(string) $ticket->status?->slug],
            'priority' => [(string) $ticket->priority],
            'type' => [(string) $ticket->type?->slug],
            // One value per tag: "is" = has the tag, "is not" = lacks it, "is one of" = has any of them.
            'tags' => $ticket->tags()->pluck('slug')->all(),
            'auto_submitted' => [$autoSubmitted ? 'yes' : 'no'],
        ];
    }

    /**
     * @param  array<string, list<string>>  $context
     */
    private function execute(EventAction $action, string $trigger, Ticket $ticket, ?TicketArticle $article, array $context): void
    {
        $config = (array) $action->config;

        switch ($action->type) {
            case 'send_mail':
                // Never answer automatic mail or non-human senders: that is how mail loops start.
                $classification = $ticket->customer?->classification;
                if ($context['auto_submitted'] === ['yes'] || ($classification && $classification !== UserClassification::Human)) {
                    return;
                }

                $recipients = array_filter(
                    array_map('trim', explode(',', $this->placeholders->render((string) ($config['to'] ?? ''), $ticket, $article))),
                    fn ($address) => filter_var($address, FILTER_VALIDATE_EMAIL),
                );

                // A chosen template is read now, so editing it changes every rule that uses it.
                if (! empty($config['template_id'])) {
                    $template = NotificationTemplate::find($config['template_id']);
                    if (! $template) {
                        Log::warning('Event rule mail skipped: its notification template no longer exists.', ['action' => $action->id]);

                        return;
                    }
                    $config['subject'] = $template->subject;
                    $config['body'] = $template->body;
                }

                if ($recipients) {
                    Mail::to($recipients)->queue(new RuleMail(
                        $this->placeholders->render((string) ($config['subject'] ?? ''), $ticket, $article),
                        $this->placeholders->render((string) ($config['body'] ?? ''), $ticket, $article),
                        $this->mailHeaders->for($ticket, $article),
                    ));
                }

                return;

            case 'webhook':
                if (empty($config['url'])) {
                    return;
                }

                // Own content: a template with placeholders, filled in now (the ticket as it is at this event).
                if (($config['format'] ?? 'standard') === 'custom') {
                    $extra = ['event' => $trigger];
                    $json = ($config['content_type'] ?? 'json') === 'json';
                    $body = $json
                        ? $this->placeholders->renderJson((string) ($config['body'] ?? ''), $ticket, $article, $extra)
                        : $this->placeholders->render((string) ($config['body'] ?? ''), $ticket, $article, null, $extra);

                    CallWebhook::dispatch((string) $config['url'], $config['secret'] ?? null, $trigger, [], $body,
                        $json ? 'application/json' : 'text/plain; charset=utf-8');

                    return;
                }

                CallWebhook::dispatch((string) $config['url'], $config['secret'] ?? null, $trigger, $this->payload($trigger, $ticket, $article, $context['changed'] ?? null));

                return;

            case 'set_status':
                if ($status = TicketStatus::find($config['status_id'] ?? null)) {
                    $ticket->transitionTo($status);
                }

                return;

            case 'set_queue':
                if ($queue = Queue::find($config['queue_id'] ?? null)) {
                    $old = $ticket->queue?->name;
                    $ticket->queue()->associate($queue)->save();
                    $ticket->recordHistory('queue_changed', 'queue', $old, $queue->name);
                }

                return;

            case 'add_tags':
            case 'remove_tags':
                $tags = (array) ($config['tags'] ?? []);
                // Later rules for the same event see the change: run() rebuilds the context per rule.
                $action->type === 'add_tags' ? $ticket->changeTags(add: $tags) : $ticket->changeTags(remove: $tags);

                return;

            case 'set_type':
                if (($type = TicketType::find($config['type_id'] ?? null)) && $type->id !== $ticket->type_id) {
                    $old = $ticket->type?->name;
                    $ticket->type()->associate($type)->save();
                    $ticket->recordHistory('type_changed', 'type', $old, $type->name);
                }

                return;

            case 'set_priority':
                $priority = (int) ($config['priority'] ?? 0);
                if ($priority >= 1 && $priority <= 5) {
                    $old = $ticket->priority;
                    $ticket->forceFill(['priority' => $priority])->save();
                    $ticket->recordHistory('priority_changed', 'priority', $old, $priority);
                }

                return;
        }
    }

    /**
     * @param  list<string>|null  $changed  what changed, for ticket_updated / ticket_trashed
     * @return array<string, mixed>
     */
    public function payload(string $trigger, Ticket $ticket, ?TicketArticle $article, ?array $changed = null): array
    {
        $ticket->loadMissing(['queue', 'status', 'customer']);

        return [
            'event' => $trigger,
            ...($changed !== null ? ['changed' => $changed] : []),
            'occurred_at' => now()->toIso8601String(),
            'ticket' => [
                'id' => $ticket->id,
                'number' => $ticket->number,
                'subject' => $ticket->subject,
                'queue' => $ticket->queue?->only(['id', 'name']),
                'status' => $ticket->status?->only(['id', 'name', 'slug']),
                'priority' => $ticket->priority,
                'source' => $ticket->source,
                'customer' => $ticket->customer?->only(['id', 'name', 'email']),
                'tags' => $ticket->tags()->pluck('name')->all(),
            ],
            'article' => $article ? [
                'id' => $article->id,
                'type' => $article->type,
                'from' => $article->from,
                'subject' => $article->subject,
                'text' => mb_substr((string) $article->body_text, 0, 5000),
            ] : null,
        ];
    }
}
