<?php

namespace App\Http\Controllers;

use App\Models\SystemSetting;
use App\Support\Brand;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Serves the pharmacy logo (L19, plan D28 decision 2): GET /branding/logo/{file}, the address Brand::logoUrl() gives.
 *
 * The logo lives on a PRIVATE disk (BRANDING_DISK), so it has no public address of its own; this route is the only way
 * to it. It is outside the auth group because the sign-in page shows the logo too.
 *
 *  - The organization is the signed-in user's; for a guest, the only organization when exactly one exists (the sign-in
 *    page's rule, Brand::guestOrganizationId()). Otherwise 404.
 *  - {file} must EQUAL the base name of that organization's CURRENT logo_path, else 404. Nothing is ever built from
 *    {file}: it is only compared. So an old (replaced) file, another organization's file, a guessed name or a path with
 *    `..` or `/` is never served.
 */
class BrandingLogoController extends Controller
{
    public function __invoke(Request $request, string $file): StreamedResponse
    {
        $organizationId = $request->user()?->organization_id ?? Brand::guestOrganizationId();
        abort_if($organizationId === null, 404);

        $path = SystemSetting::forOrganization($organizationId)->value('logo_path');
        abort_unless(is_string($path) && $path !== '' && $file === basename($path), 404);

        // The type comes from the stored extension, which came from the file's content at upload (never the browser's).
        $contentType = Brand::LOGO_CONTENT_TYPES[strtolower(pathinfo($path, PATHINFO_EXTENSION))] ?? null;
        abort_if($contentType === null, 404);

        $disk = Brand::logoDisk();

        if (! $disk->exists($path)) {
            // The pages do not check the disk (that would cost a disk call on every page load), so while the saved path
            // names a missing file every page load asks for it again and logs this again, until the Administrator
            // replaces or removes the logo. Accepted: it only happens if the file was lost outside the app.
            Log::warning('The pharmacy logo file is missing.', ['organization_id' => $organizationId, 'path' => $path]);
            abort(404);
        }

        return $disk->response($path, null, [
            'Content-Type' => $contentType,
            // Never let a browser guess another type from the bytes.
            'X-Content-Type-Options' => 'nosniff',
            // A replaced logo gets a new random name, so its address changes: an old copy can be kept for a year.
            // `private`: only the browser caches it, never a shared cache (it depends on who is signed in).
            'Cache-Control' => 'private, max-age=31536000, immutable',
            // Opened on its own, the file can run nothing (as the framework's own file server answers).
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }
}
