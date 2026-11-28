<?php

namespace App\Enums;

enum Role: string
{
    case Admin = 'admin';
    case Manager = 'manager';
    case User = 'user';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Quản trị',
            self::Manager => 'Quản lý',
            self::User => 'Người dùng',
        };
    }

    public function isStaff(): bool
    {
        return $this !== self::User;
    }
}
