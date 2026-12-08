<?php

namespace App\Enums;

enum UserType: string
{
    case Admin = 'admin';
    case Operator = 'operator';
    case Customer = 'customer';

    public function isStaff(): bool
    {
        return $this !== self::Customer;
    }
}
