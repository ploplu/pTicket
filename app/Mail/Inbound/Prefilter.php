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
            $tags = array_merge($tags, (array) $rule->tags); // Every matching rule tags, whatever it does otherwise.
            $routed = $ruleQueue !== null || $ruleTrash;

            match ($rule->action) {
                'classify' => $ruleClassification ??= $rule->classification,
                'queue' => $routed ?: $ruleQueue = $rule->target_queue_id,
                'trash' => $routed ?: $ruleTrash = true,
                default => null,
            };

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

    public function ruleMatches(PrefilterRule $rule, InboundMessage $message): bool
    {
        $values = match ($rule->match_field) {
            'recipient' => $message->recipients(),
            'sender' => [$message->fromEmail],
            'subject' => [$message->subject],
            'header' => $rule->header_name ? $message->headerValues($rule->header_name) : [],
            default => [],
        };

        foreach ($values as $value) {
            if ($rule->matches($value)) {
                return true;
            }
        }

        return false;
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
