<?php

namespace App\Enums;

/**
 * The approved prescription states (DATABASE_DESIGN.md section 29, L14 plan D23). A new prescription is Pending;
 * Process makes it Processing; Cancel (from Pending or Processing) makes it Cancelled for good; only the dispensing
 * checkout makes it Dispensed, and only the cancellation of that sale returns it to Pending. There is no partial
 * dispensing state.
 */
enum PrescriptionStatus: string
{
    case Pending = 'Pending';
    case Processing = 'Processing';
    case Dispensed = 'Dispensed';
    case Cancelled = 'Cancelled';

    /** The frozen badge colour: Dispensed green, Cancelled red, Processing blue, Pending amber. */
    public function badgeClass(): string
    {
        return match ($this) {
            self::Dispensed => 'success',
            self::Cancelled => 'danger',
            self::Processing => 'info',
            self::Pending => 'warning',
        };
    }

    /** The frozen badge icon. */
    public function icon(): string
    {
        return match ($this) {
            self::Dispensed => 'circle-check',
            self::Cancelled => 'circle-x',
            self::Processing => 'loader-circle',
            self::Pending => 'clock-3',
        };
    }

    /** Pending and Processing: the prescription can still be edited, cancelled and dispensed (the frozen editable()). */
    public function isOpen(): bool
    {
        return $this === self::Pending || $this === self::Processing;
    }
}
