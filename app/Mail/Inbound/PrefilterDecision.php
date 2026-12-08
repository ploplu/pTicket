<?php

namespace App\Mail\Inbound;

use App\Enums\UserClassification;

/**
 * Outcome of the pre-filter for one message.
 */
final class PrefilterDecision
{
    /**
     * @param  list<string>  $matchedRules  names of the rules that fired
     * @param  string  $reason  what decided the destination: rule | spam | newsletter | default
     * @param  bool  $classifiedByRule  only rule classifications overwrite a known sender's classification
     * @param  list<string>  $tags  tag names from the matching rules, added to the mail's ticket
     */
    public function __construct(
        public readonly ?int $queueId,
        public readonly bool $trash,
        public readonly UserClassification $classification,
        public readonly array $matchedRules = [],
        public readonly string $reason = '',
        public readonly bool $classifiedByRule = false,
        public readonly array $tags = [],
    ) {}
}
