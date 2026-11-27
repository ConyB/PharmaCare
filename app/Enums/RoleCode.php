<?php

namespace App\Enums;

/**
 * The three approved role codes, stored in `roles.code`. This is the only place
 * that spells them out; the rest of the code uses these cases.
 */
enum RoleCode: string
{
    case Admin = 'ADMIN';
    case Pharmacist = 'PHARMACIST';
    case Cashier = 'CASHIER';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Administrator',
            self::Pharmacist => 'Pharmacist',
            self::Cashier => 'Cashier',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Admin => 'Full access to the pharmacy system, users and settings.',
            self::Pharmacist => 'Medicines, stock, receiving, prescriptions and sales for the assigned branch.',
            self::Cashier => 'Point of sale, sales history and receipts for the assigned branch.',
        };
    }
}
