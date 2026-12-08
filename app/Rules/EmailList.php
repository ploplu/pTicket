<?php

namespace App\Rules;

use App\Models\TicketArticle;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A comma- or semicolon-separated list of email addresses.
 */
class EmailList implements ValidationRule
{
    public function __construct(private readonly int $max = 50) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $addresses = TicketArticle::splitAddresses((string) $value);

        if (count($addresses) > $this->max) {
            $fail(__('tickets.too_many_recipients', ['max' => $this->max]));

            return;
        }

        foreach ($addresses as $address) {
            if (! filter_var($address, FILTER_VALIDATE_EMAIL)) {
                $fail(__('tickets.invalid_address', ['address' => $address]));

                return;
            }
        }
    }
}
