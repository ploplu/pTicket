<?php

namespace App\Mail\Inbound;

use App\Enums\UserClassification;
use App\Models\MailAccount;
use App\Models\MailAlias;
use App\Models\PrefilterRule;
use App\Models\Queue;
use App\Models\Tag;
use App\Models\User;
use App\Support\Settings;

/**
 * Decides where an inbound message goes and how its sender is classified.
 *
 * Classification: matching rule > spam flag set by the mail server > the
 * sender's stored classification > header heuristics > human.
 *
 * Destination: matching rule (queue/trash) > spam/newsletter target setting >
 * alias of the recipient address > the account's default queue > the
 * system default queue.
 */
class Prefilter
{
    public function __construct(private readonly Settings $settings) {}

    public function decide(MailAccount $account, InboundMessage $message, ?User $sender): PrefilterDecision
    {
        $ruleQueue = null;
        $ruleTrash = false;
        $ruleClassification = null;
        $matched = [];
        $tags = [];

        foreach (PrefilterRule::query()->forAccount($account->id)->get() as $rule) {
            if (! $this->ruleMatches($rule, $message)) {
                continue;
            }

            $matched[] = $rule->name;

            // The first rule that routes wins, and so does the first that classifies.
            foreach ($rule->actionList() as $action) {
                $routed = $ruleQueue !== null || $ruleTrash;
                $queueId = (int) ($action['queue_id'] ?? 0);

                switch ($action['type'] ?? null) {
                    case 'classify':
                        $ruleClassification ??= UserClassification::tryFrom((string) ($action['classification'] ?? ''));
                        break;
                    case 'queue':
                        // A deleted queue leaves its id behind in the rule: skip it.
                        if (! $routed && Queue::whereKey($queueId)->exists()) {
                            $ruleQueue = $queueId;
                        }
                        break;
                    case 'trash':
                        $ruleTrash = $ruleTrash || ! $routed;
                        break;
                    case 'tag':
                        $tags = array_merge($tags, (array) ($action['tags'] ?? []));
                        break;
                }
            }

            if ($rule->stop_processing) {
                break;
            }
        }

        $classification = $ruleClassification
            ?? ($this->flaggedAsSpam($message) ? UserClassification::Spam : null)
            ?? $sender?->classification
            ?? $this->detect($message)
            ?? UserClassification::Human;

        $byRule = $ruleClassification !== null;
        $tags = Tag::parse($tags);

        if ($ruleTrash) {
            return new PrefilterDecision(null, true, $classification, $matched, 'rule', $byRule, $tags);
        }

        if ($ruleQueue) {
            return new PrefilterDecision($ruleQueue, false, $classification, $matched, 'rule', $byRule, $tags);
        }

        $target = match ($classification) {
            UserClassification::Spam => $this->settings->get('prefilter_spam_target', 'trash'),
            UserClassification::Newsletter => $this->settings->get('prefilter_newsletter_target', 'default'),
            default => 'default',
        };

        if ($target === 'trash') {
            return new PrefilterDecision(null, true, $classification, $matched, $classification->value, $byRule, $tags);
        }

        if (is_numeric($target) && Queue::whereKey((int) $target)->exists()) {
            return new PrefilterDecision((int) $target, false, $classification, $matched, $classification->value, $byRule, $tags);
        }

        return new PrefilterDecision($this->defaultQueue($account, $message), false, $classification, $matched, 'default', $byRule, $tags);
    }

    /**
     * All conditions (or any, per the rule) must match. A rule without
     * conditions never matches.
     */
    public function ruleMatches(PrefilterRule $rule, InboundMessage $message): bool
    {
        $conditions = $rule->conditionList();

        if ($conditions === []) {
            return false;
        }

        foreach ($conditions as $condition) {
            $hit = $this->conditionMatches($condition, $message);

            if ($rule->match_all && ! $hit) {
                return false;
            }

            if (! $rule->match_all && $hit) {
                return true;
            }
        }

        return $rule->match_all;
    }

    /**
     * A positive condition matches when one of the field's values does
     * (e.g. one of several recipients); a negated one when none does,
     * so "header does not contain" also holds when the header is missing.
     *
     * @param  array<string, mixed>  $condition
     */
    public function conditionMatches(array $condition, InboundMessage $message): bool
    {
        $header = (string) ($condition['header'] ?? '');
        $values = match ($condition['field'] ?? null) {
            'recipient' => $message->recipients(),
            'sender' => [$message->fromEmail],
            'subject' => [$message->subject],
            'header' => $header !== '' ? $message->headerValues($header) : [],
            default => [],
        };

        $type = (string) ($condition['type'] ?? 'exact');
        $pattern = (string) ($condition['pattern'] ?? '');
        $any = false;

        foreach ($values as $value) {
            if (PrefilterRule::valueMatches($type, $pattern, (string) $value)) {
                $any = true;
                break;
            }
        }

        return PrefilterRule::isNegated($type) ? ! $any : $any;
    }

    /**
     * Header-based guess for senders without a stored classification.
     */
    public function detect(InboundMessage $message): ?UserClassification
    {
        if ($this->flaggedAsSpam($message)) {
            return UserClassification::Spam;
        }

        $precedence = strtolower((string) $message->header('precedence'));

        if ($message->header('list-unsubscribe') !== null || $message->header('list-id') !== null
            || in_array($precedence, ['bulk', 'list'], true)) {
            return UserClassification::Newsletter;
        }

        $local = strtolower(strstr($message->fromEmail, '@', true) ?: '');

        if ($message->isAutoSubmitted()
            || in_array($local, ['mailer-daemon', 'postmaster', 'noreply', 'no-reply', 'donotreply', 'do-not-reply'], true)) {
            return UserClassification::NonHuman;
        }

        return null;
    }

    private function flaggedAsSpam(InboundMessage $message): bool
    {
        if (strtolower(trim((string) $message->header('x-spam-flag'))) === 'yes'
            || strtolower(trim((string) $message->header('x-spam'))) === 'yes'
            || str_starts_with(strtolower(trim((string) $message->header('x-spam-status'))), 'yes')) {
            return true;
        }

        // Microsoft 365 spam confidence level: 5 and above is spam.
        $scl = $message->header('x-ms-exchange-organization-scl');

        return $scl !== null && is_numeric(trim($scl)) && (int) $scl >= 5;
    }

    private function defaultQueue(MailAccount $account, InboundMessage $message): ?int
    {
        $aliasQueue = MailAlias::query()
            ->whereIn('address', $message->recipients())
            ->whereNotNull('queue_id')
            ->value('queue_id');

        return $aliasQueue
            ?? $account->default_queue_id
            ?? $this->settings->get('default_queue_id')
            ?? Queue::query()->orderBy('position')->orderBy('id')->value('id');
    }
}
