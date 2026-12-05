<?php

namespace App\Enums;

enum UserRole: string
{
    case Admin = 'admin';
    case Supervisor = 'supervisor';
    case Officer = 'officer';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Administrator',
            self::Supervisor => 'Pengawas',
            self::Officer => 'Pengurus',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Admin => 'pink',
            self::Supervisor => 'violet',
            self::Officer => 'blue',
        };
    }
}
