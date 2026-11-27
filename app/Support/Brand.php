<?php

namespace App\Support;

use App\Models\Organization;
use App\Models\SystemSetting;
use Illuminate\Support\Facades\Storage;

/**
 * The pharmacy name and logo shown in the shell and on the sign-in pages.
 */
class Brand
{
    public const DEFAULT_NAME = 'PharmaCare Pharmacy';

    public function __construct(
        public readonly string $name,
        public readonly ?string $logoUrl,
    ) {}

    public static function default(): self
    {
        return new self(self::DEFAULT_NAME, null);
    }

    /**
     * The signed-in user's organization settings. Falls back to the default brand
     * when the settings row is missing.
     */
    public static function forOrganization(Organization|int $organization): self
    {
        $settings = SystemSetting::forOrganization($organization)->first();

        return $settings instanceof SystemSetting ? self::fromSettings($settings) : self::default();
    }

    /**
     * Signed-out pages: the organization's brand only when exactly one organization
     * exists, otherwise the default brand (never one tenant's brand among several).
     */
    public static function forGuest(): self
    {
        $organizationIds = Organization::query()->limit(2)->pluck('id');

        return $organizationIds->count() === 1 ? self::forOrganization($organizationIds->first()) : self::default();
    }

    private static function fromSettings(SystemSetting $settings): self
    {
        return new self(
            $settings->pharmacy_name,
            $settings->logo_path ? Storage::url($settings->logo_path) : null,
        );
    }
}
