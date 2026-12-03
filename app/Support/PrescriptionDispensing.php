<?php

namespace App\Support;

/**
 * What turns a checkout into the dispensing of a prescription (L14, plan D23): the prescription and the fingerprint of
 * the customer and items the dispensing page showed. SaleCheckoutService checks both again on the locked prescription
 * row, so the sale is made of exactly what the user saw, and only once.
 */
final readonly class PrescriptionDispensing
{
    public function __construct(
        public int $prescriptionId,
        public string $fingerprint,
    ) {}
}
