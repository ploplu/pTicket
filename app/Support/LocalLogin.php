<?php

namespace App\Support;

use App\Auth\Directory\DirectoryLogin;
use App\Auth\Microsoft\MicrosoftLogin;
use App\Models\User;

/**
 * Whether people may sign in with a password stored here (setting "local_login",
 * one switch for staff and one for customers). Directory accounts are not
 * affected: the directory checks their password. Staff sign-in with a local
 * password stays allowed as long as neither Microsoft nor the directory is
 * enabled, so switching those off later cannot lock everyone out.
 */
class LocalLogin
{
    public const SETTING = 'local_login';

    public function __construct(
        private readonly Settings $settings,
        private readonly MicrosoftLogin $microsoft,
        private readonly DirectoryLogin $directory,
    ) {}

    /**
     * The stored switches.
     *
     * @return array{staff: bool, customers: bool}
     */
    public function all(): array
    {
        $stored = (array) $this->settings->get(self::SETTING, []);

        return ['staff' => (bool) ($stored['staff'] ?? true), 'customers' => (bool) ($stored['customers'] ?? true)];
    }

    /**
     * @param  array{staff: bool, customers: bool}  $values
     */
    public function save(array $values): void
    {
        $this->settings->set(self::SETTING, ['staff' => (bool) $values['staff'], 'customers' => (bool) $values['customers']]);
    }

    /** Whether staff can sign in another way than with a local password. */
    public function staffHasOtherMethod(): bool
    {
        return $this->microsoft->enabled() || $this->directory->enabled();
    }

    public function staffAllowed(): bool
    {
        return $this->all()['staff'] || ! $this->staffHasOtherMethod();
    }

    public function customersAllowed(): bool
    {
        return $this->all()['customers'];
    }

    public function allows(User $user): bool
    {
        if ($user->usesDirectory()) {
            return true;
        }

        return $user->isStaff() ? $this->staffAllowed() : $this->customersAllowed();
    }

    /** Whether the login page needs its email and password form. */
    public function formNeeded(): bool
    {
        return $this->directory->enabled() || $this->staffAllowed() || $this->customersAllowed();
    }
}
