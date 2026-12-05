<?php

namespace App\Enums;

enum PaymentMethod: string
{
    case Cash = 'cash';
    case Transfer = 'transfer';
    case QRIS = 'qris';

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Cash',
            self::Transfer => 'Bank Transfer',
            self::QRIS => 'QRIS',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Cash => 'lime',
            self::Transfer => 'cyan',
            self::QRIS => 'fuchsia',
        };
    }
}
