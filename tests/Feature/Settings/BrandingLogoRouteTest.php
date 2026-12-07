<?php

// The logo route (L19, plan D28 decision 2): GET /branding/logo/{file} serves ONLY the current logo of the signed-in
// user's organization (a guest: the only organization), from the private branding disk.

use App\Models\Organization;
use App\Models\SystemSetting;
use App\Support\Brand;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

beforeEach(fn () => Storage::fake(config('branding.disk')));

test('the current logo is served with its content type, nosniff and a long private cache, never no-store', function (string $type, string $contentType) {
    [, $organization] = signedInAs('cashier');
    $path = storeLogo(SystemSetting::factory()->for($organization)->create(), $type);

    $response = $this->get(Brand::logoUrl($path))->assertOk();

    expect($response->headers->get('Content-Type'))->toBe($contentType)
        ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($response->headers->get('Cache-Control'))->toContain('private')->toContain('max-age=31536000')->toContain('immutable')->not->toContain('no-store')
        ->and($response->headers->get('Content-Security-Policy'))->toBe("default-src 'none'; sandbox")
        ->and($response->headers->get('Content-Disposition'))->toStartWith('inline')
        ->and($response->streamedContent())->toBe(imageBytes($type));
})->with([
    'png' => ['png', 'image/png'],
    'jpg' => ['jpg', 'image/jpeg'],
    'webp' => ['webp', 'image/webp'],
]);

test('the address is the app route with the file name only, never a /storage address', function () {
    expect(Brand::logoUrl('logos/7/abc.png'))->toBe(route('branding.logo', ['file' => 'abc.png']))
        ->and(Brand::logoUrl(null))->toBeNull()
        ->and(Brand::logoUrl(''))->toBeNull();
});

test('an old, guessed, another organization\'s or path-like name is a 404', function () {
    [, $organization] = signedInAs('admin');
    $settings = SystemSetting::factory()->for($organization)->create();
    $old = storeLogo($settings);
    $current = storeLogo($settings); // replaced: the old file is still on the disk here, but it is not the current one
    $other = storeLogo(SystemSetting::factory()->for(Organization::factory()->create())->create());

    expect(Storage::disk(config('branding.disk'))->exists($old))->toBeTrue();
    $this->get(Brand::logoUrl($current))->assertOk();

    foreach ([basename($old), basename($other), 'guessed.png', '..', '.', '%2E%2E', 'x%2F..%2F'.basename($current), str_replace('.png', '.PNG', basename($current))] as $file) {
        $this->get('/branding/logo/'.$file)->assertNotFound();
    }
    $this->get('/branding/logo/'.$organization->id.'/'.basename($current))->assertNotFound();
    $this->get('/branding/logo/../'.basename($current))->assertNotFound();
});

test('without a logo, or without a settings row, nothing is served', function () {
    [, $organization] = signedInAs('admin');

    $this->get('/branding/logo/anything.png')->assertNotFound();

    SystemSetting::factory()->for($organization)->create();
    $this->get('/branding/logo/anything.png')->assertNotFound();
});

test('a missing file is a 404 and is logged', function () {
    [, $organization] = signedInAs('admin');
    $path = storeLogo(SystemSetting::factory()->for($organization)->create());
    Storage::disk(config('branding.disk'))->delete($path);
    Log::spy();

    $this->get(Brand::logoUrl($path))->assertNotFound();

    Log::shouldHaveReceived('warning')->once()->with('The pharmacy logo file is missing.', ['organization_id' => $organization->id, 'path' => $path]);
});

test('a guest gets the logo only when exactly one organization exists', function () {
    $organization = Organization::factory()->create();
    $path = storeLogo(SystemSetting::factory()->for($organization)->create());

    $this->get(Brand::logoUrl($path))->assertOk();

    Organization::factory()->create();
    $this->get(Brand::logoUrl($path))->assertNotFound();
});

test('a signed-in user of another organization never gets this organization\'s logo', function () {
    $organization = Organization::factory()->create();
    $path = storeLogo(SystemSetting::factory()->for($organization)->create());
    [, $mine] = signedInAs('admin');
    SystemSetting::factory()->for($mine)->create();

    $this->get(Brand::logoUrl($path))->assertNotFound();
});

test('the shell, the sign-in pages, the receipt page and the print page all point at the logo route', function () {
    [$cashier, $organization] = signedInAs('cashier');
    $url = e(Brand::logoUrl(storeLogo(SystemSetting::factory()->for($organization)->create(['pharmacy_name' => 'Hope Pharmacy']))));
    $receipt = saleWithReceipt($cashier);

    expect($this->get(route('dashboard'))->getContent())->toContain('<span class="brand-mark"><img src="'.$url.'" alt=""></span>')
        ->and($this->get(route('receipts.show', $receipt))->getContent())->toContain('<img class="receipt-logo" src="'.$url.'" alt="Hope Pharmacy logo">')
        ->and($this->get(route('receipts.print', $receipt))->getContent())->toContain('<img class="receipt-logo" src="'.$url.'" alt="Hope Pharmacy logo">');

    auth()->logout();
    foreach ([route('login'), route('password.request')] as $page) {
        expect($this->get($page)->getContent())->toContain('<img class="auth-custom-logo" src="'.$url.'" alt="">')->not->toContain('/storage/');
    }
});

test('no application code builds the logo address with Storage::url any more', function () {
    $callers = collect(File::allFiles(app_path()))->filter(fn ($file): bool => str_contains($file->getContents(), 'Storage::url('));

    expect($callers->map->getRelativePathname()->values()->all())->toBe([]);
});

test('the branding disk must be private', function (string $disk) {
    config(['branding.disk' => $disk]);

    expect(fn () => Brand::logoDisk())->toThrow(LogicException::class, 'BRANDING_DISK must name a private disk.');
})->with(['public', 'no-such-disk']);
