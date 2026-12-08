<?php

namespace App\Support;

use App\Models\Organization;
use App\Models\SystemSetting;

/**
 * The branding printed on a receipt (L13, plan D22 decision 1): the pharmacy name, logo, receipt header and footer of the
 * receipt's ORGANIZATION, read live from system_settings (no snapshot), so the receipt page and the print page show the
 * same thing. Identity and money are never read here: they come from the receipt and its sale. The organization's own
 * phone, email and address are not printed (the frozen receipt prints the branch's contact).
 *
 * A class of its own rather than more fields on Brand, which serves the shell and the sign-in pages.
 */
class ReceiptBranding
{
    public function __construct(
        public readonly string $name,
        public readonly ?string $logoUrl,
        public readonly ?string $header,
        public readonly ?string $footer,
    ) {}

    /** The settings row of the organization; without one, the default name (as Brand) and nothing else. */
    public static function forOrganization(Organization|int $organization): self
    {
        $settings = SystemSetting::forOrganization($organization)->first();

        if (! $settings instanceof SystemSetting) {
            return new self(Brand::DEFAULT_NAME, null, null, null);
        }

        return new self(
            $settings->pharmacy_name,
            // The same address as the shell's logo: Brand::logoUrl() is the one place (L19, plan D28).
            Brand::logoUrl($settings->logo_path),
            self::text($settings->receipt_header),
            self::text($settings->receipt_footer),
        );
    }

    /** A header or footer of only spaces or line breaks is no header or footer. */
    private static function text(?string $value): ?string
    {
        return $value !== null && trim($value) !== '' ? trim($value) : null;
    }
}
