<?php

namespace App\Enums;

/**
 * The stock movement types (DATABASE_DESIGN.md section 20). Each workflow adds its own case when it is built, with its
 * frozen label and badge below, so this list never suggests a workflow that does not exist yet: PURCHASE_RECEIPT (L10
 * receiving), ADJUSTMENT_IN / ADJUSTMENT_OUT / EXPIRED / DAMAGED (L11B, StockAdjustmentService; Opening Stock is an
 * ADJUSTMENT_IN), SALE (L12, SaleCheckoutService: one movement per batch a sale took), SALE_CANCELLED (L12B,
 * SaleCancellationService: one IN movement per allocation of a cancelled sale, giving each batch back exactly what the
 * sale took; it is not a return). RETURN_IN and RETURN_OUT are deferred with returns.
 */
enum MovementType: string
{
    case PurchaseReceipt = 'PURCHASE_RECEIPT';
    case Sale = 'SALE';
    case SaleCancelled = 'SALE_CANCELLED';
    case AdjustmentIn = 'ADJUSTMENT_IN';
    case AdjustmentOut = 'ADJUSTMENT_OUT';
    case Expired = 'EXPIRED';
    case Damaged = 'DAMAGED';

    /**
     * The types an Administrator chooses in the Adjust / Write Off modal, in the modal's order.
     *
     * @return list<self>
     */
    public static function adjustable(): array
    {
        return [self::AdjustmentIn, self::AdjustmentOut, self::Expired, self::Damaged];
    }

    /** Each type has ONE direction; it is never read from a request. */
    public function direction(): MovementDirection
    {
        return match ($this) {
            self::PurchaseReceipt, self::AdjustmentIn, self::SaleCancelled => MovementDirection::In,
            self::Sale, self::AdjustmentOut, self::Expired, self::Damaged => MovementDirection::Out,
        };
    }

    /** The frozen stock-movements.js typeLabel(). */
    public function label(): string
    {
        return match ($this) {
            self::PurchaseReceipt => 'Purchase Receipt',
            self::Sale => 'Sale',
            self::SaleCancelled => 'Sale Cancelled',
            self::AdjustmentIn => 'Adjustment In',
            self::AdjustmentOut => 'Adjustment Out',
            self::Expired => 'Expired Stock',
            self::Damaged => 'Damaged Stock',
        };
    }

    /** The frozen typeBadge(): adjustments warning, a sale info, everything else (a sale cancellation too) neutral. */
    public function badgeClass(): string
    {
        return match ($this) {
            self::AdjustmentIn, self::AdjustmentOut => 'warning',
            self::Sale => 'info',
            self::PurchaseReceipt, self::SaleCancelled, self::Expired, self::Damaged => 'neutral',
        };
    }
}
