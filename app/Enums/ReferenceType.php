<?php

namespace App\Enums;

/**
 * The kinds of reference number the server generates (DATABASE_DESIGN.md section 41): where each one is stored and its
 * prefix. Purchase (L9), Adjustment (L11B: one ADJ- number per adjustment action, stored on its one stock movement), Sale
 * and Receipt (L12: one SAL- number per sale and one RCP- number per receipt, made in the same checkout transaction).
 * Prescription (L14: one PRE- number per prescription, made by PrescriptionService under the organization row lock) is one
 * more case with the table and column that hold the number; ReferenceNumberService needed no other change.
 */
enum ReferenceType: string
{
    case Purchase = 'PUR';
    case Adjustment = 'ADJ';
    case Sale = 'SAL';
    case Receipt = 'RCP';
    case Prescription = 'PRE';

    public function prefix(): string
    {
        return $this->value;
    }

    public function table(): string
    {
        return match ($this) {
            self::Purchase => 'purchases',
            self::Adjustment => 'stock_movements',
            self::Sale => 'sales',
            self::Receipt => 'receipts',
            self::Prescription => 'prescriptions',
        };
    }

    public function column(): string
    {
        return match ($this) {
            self::Purchase => 'purchase_reference',
            self::Adjustment => 'reference_number',
            self::Sale => 'sale_reference',
            self::Receipt => 'receipt_number',
            self::Prescription => 'prescription_reference',
        };
    }
}
