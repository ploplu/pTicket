<?php

namespace App\Auth\Directory;

interface Directory
{
    /**
     * Verifies a login (username or email) and password against the directory.
     *
     * @param  list<string>  $groupDns  the groups to check membership of
     * @return DirectoryUser|null null when the person is unknown or the password is wrong
     *
     * @throws DirectoryException when the directory cannot be reached or is misconfigured
     */
    public function authenticate(string $login, string $password, array $groupDns): ?DirectoryUser;

    /**
     * Connects and binds with the service account; returns a short description of the server.
     *
     * @throws DirectoryException
     */
    public function test(): string;
}
