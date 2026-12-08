<?php

namespace App\Support;

use App\Models\Organization;
use App\Models\SystemSetting;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use LogicException;

/**
 * The pharmacy name and logo shown in the shell and on the sign-in pages.
 *
 * The logo's address comes from logoUrl() ONLY (L19, plan D28 decision 2), so the shell, the sign-in pages, the receipt,
 * the print page and the settings preview can never disagree.
 */
class Brand
{
    public const DEFAULT_NAME = 'PharmaCare Pharmacy';

    /**
     * The logo types the upload accepts, by the extension the stored file gets. That extension is guessed from the file's
     * CONTENT at upload (UploadedFile::hashName()), never from the browser, so the logo route can send this type safely.
     */
    public const LOGO_CONTENT_TYPES = [
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'webp' => 'image/webp',
    ];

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
        $organizationId = self::guestOrganizationId();

        return $organizationId !== null ? self::forOrganization($organizationId) : self::default();
    }

    /**
     * The organization a signed-out visitor sees: the only one when exactly one exists, otherwise none. The sign-in
     * pages and the logo route both use this one rule.
     */
    public static function guestOrganizationId(): ?int
    {
        $organizationIds = Organization::query()->limit(2)->pluck('id');

        return $organizationIds->count() === 1 ? (int) $organizationIds->first() : null;
    }

    /**
     * The address of a stored logo, or null without one: the app's own route with the file's base name only.
     *
     * Not the Storage facade's url() method: on the private `local` disk that gives /storage/<path>, and the framework's file route there
     * refuses every unsigned request (403 locally, 404 in production), so the image would be broken. The route checks
     * the organization and serves only its CURRENT file name (App\Http\Controllers\BrandingLogoController).
     */
    public static function logoUrl(?string $logoPath): ?string
    {
        return $logoPath !== null && $logoPath !== '' ? route('branding.logo', ['file' => basename($logoPath)]) : null;
    }

    /**
     * The disk the logo is stored on (config/branding.php). A public disk is refused: the logo must only be reachable
     * through the logo route, which decides who may see it (the same rule as CSV_IMPORT_DISK).
     */
    public static function logoDisk(): Filesystem
    {
        $name = (string) config('branding.disk');

        if ($name === 'public' || config("filesystems.disks.{$name}.visibility") === 'public' || config("filesystems.disks.{$name}") === null) {
            throw new LogicException('BRANDING_DISK must name a private disk.');
        }

        return Storage::disk($name);
    }

    private static function fromSettings(SystemSetting $settings): self
    {
        return new self($settings->pharmacy_name, self::logoUrl($settings->logo_path));
    }
}
