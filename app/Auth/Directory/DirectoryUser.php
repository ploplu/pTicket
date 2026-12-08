<?php

namespace App\Auth\Directory;

/**
 * A person found in the directory whose password was just verified.
 */
final class DirectoryUser
{
    /**
     * @param  list<string>  $groups  the configured group DNs the person is a member of (lower case)
     */
    public function __construct(
        public readonly string $dn,
        public readonly string $username,
        public readonly string $email,
        public readonly string $name,
        public readonly array $groups,
    ) {}
}
