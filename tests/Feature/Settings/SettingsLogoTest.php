<?php

// System Settings > Branding (L19, plan D28 decisions 2-4): the logo upload and Remove Logo. The file is checked by its
// CONTENT (finfo, getimagesize), stored under a server-made random name on the private branding disk, and the old file is
// deleted only after the new path is committed.

use App\Models\Organization;
use App\Models\SystemSetting;
use App\Services\SystemSettingService;
use App\Support\Brand;
use App\Support\SettingFieldRules;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake(config('branding.disk'));
    [$this->admin, $this->organization, , $this->settings] = signedInSettingsAdministrator(['pharmacy_name' => 'Hope Pharmacy']);
});

/** Every file on the branding disk, sorted. */
function brandingFiles(): array
{
    return collect(Brand::logoDisk()->allFiles())->sort()->values()->all();
}

test('a PNG, JPG or WEBP logo is stored as logos/<organization>/<40 random characters>.<type from the content> and shown', function (string $type, string $clientName, string $clientType, string $extension) {
    $this->post(route('settings.logo.update'), ['_page_form' => 'settings-brand', 'logo_file' => logoUpload(imageBytes($type), $clientName, $clientType)])
        ->assertRedirect(route('settings.edit'))
        ->assertSessionHas('toast', ['type' => 'success', 'message' => 'Branding updated successfully.']);

    $path = settingsRow($this->settings)['logo_path'];

    expect($path)->toMatch('#^logos/'.$this->organization->id.'/[A-Za-z0-9]{40}\.'.$extension.'$#')
        ->and(brandingFiles())->toBe([$path])
        ->and(Brand::logoDisk()->get($path))->toBe(imageBytes($type))
        ->and($this->get(route('branding.logo', ['file' => basename($path)]))->assertOk()->streamedContent())->toBe(imageBytes($type))
        ->and($this->get(route('settings.edit'))->getContent())->toContain('<div class="brand-preview"><img src="'.e(route('branding.logo', ['file' => basename($path)])).'" alt="Hope Pharmacy logo"></div>');
})->with([
    'png' => ['png', 'my logo.png', 'image/png', 'png'],
    'jpg' => ['jpg', 'logo.jpeg', 'image/jpeg', 'jpg'],
    'webp' => ['webp', 'logo.webp', 'image/webp', 'webp'],
    'the client name and type are never used' => ['png', '../../evil.PNG', 'text/html', 'png'],
]);

test('a wrong file is refused under the logo field, nothing is stored and the logo is unchanged', function (Closure $upload, string $message) {
    $old = storeLogo($this->settings);

    $this->post(route('settings.logo.update'), ['_page_form' => 'settings-brand', 'logo_file' => $upload()])
        ->assertRedirect(route('settings.edit'))
        ->assertSessionHasErrors(['logo_file' => $message], null, 'settingsBrand');

    expect(settingsRow($this->settings)['logo_path'])->toBe($old)
        ->and(brandingFiles())->toBe([$old]);
})->with([
    'a text file named .png' => [fn () => logoUpload('just some text', 'logo.png', 'image/png'), SettingFieldRules::LOGO_MESSAGE],
    'a real PNG named .txt' => [fn () => logoUpload(pngImage(), 'logo.txt', 'image/png'), SettingFieldRules::LOGO_MESSAGE],
    'an SVG (it can carry script)' => [fn () => logoUpload(imageBytes('svg'), 'logo.svg', 'image/svg+xml'), SettingFieldRules::LOGO_MESSAGE],
    'an SVG named .png' => [fn () => logoUpload(imageBytes('svg'), 'logo.png', 'image/png'), SettingFieldRules::LOGO_MESSAGE],
    'a GIF' => [fn () => logoUpload(imageBytes('gif'), 'logo.gif', 'image/gif'), SettingFieldRules::LOGO_MESSAGE],
    'one byte over 1 MB' => [fn () => logoUpload(str_pad(pngImage(), 1048577, "\0"), 'logo.png'), SettingFieldRules::LOGO_MESSAGE],
    'wider than 2000 pixels' => [fn () => logoUpload(pngImage(3000, 10), 'logo.png'), SettingFieldRules::LOGO_DIMENSIONS_MESSAGE],
    'taller than 2000 pixels' => [fn () => logoUpload(pngImage(10, 2001), 'logo.png'), SettingFieldRules::LOGO_DIMENSIONS_MESSAGE],
    'an upload PHP refused (over upload_max_filesize)' => [fn () => logoUpload('', 'logo.png', 'image/png', UPLOAD_ERR_INI_SIZE), SettingFieldRules::LOGO_MESSAGE],
    'no file' => [fn () => null, SettingFieldRules::LOGO_REQUIRED_MESSAGE],
    'text instead of a file' => [fn () => 'logos/1/x.png', SettingFieldRules::LOGO_MESSAGE],
]);

test('exactly 1 MB and exactly 2000 x 2000 pixels are accepted', function () {
    $this->post(route('settings.logo.update'), ['logo_file' => logoUpload(str_pad(pngImage(), 1048576, "\0"), 'logo.png')])->assertSessionHasNoErrors();
    $this->post(route('settings.logo.update'), ['logo_file' => logoUpload(pngImage(2000, 2000), 'logo.png')])->assertSessionHasNoErrors();

    expect(brandingFiles())->toHaveCount(1);
});

test('a refused upload reopens the page with the message under the field, the error toast, and the other forms untouched', function () {
    $this->post(route('settings.logo.update'), ['_page_form' => 'settings-brand', 'logo_file' => logoUpload('text', 'logo.png')]);

    $html = $this->get(route('settings.edit'))->getContent();

    expect($html)->toMatch('#<input id="logoFile" class="form-control\s+is-invalid\s*" name="logo_file" type="file" accept="image/png,image/jpeg,image/webp">#')
        ->toContain('<div class="invalid-feedback" data-error-for="logo_file">'.SettingFieldRules::LOGO_MESSAGE.'</div>')
        ->toContain('Please correct the highlighted fields.')
        ->not->toMatch('#id="settingName" class="form-control\s+is-invalid#');
});

test('a request over post_max_size comes back to the page with the frozen message (it never reaches the form request)', function () {
    $old = storeLogo($this->settings);
    $tooLarge = ['CONTENT_LENGTH' => (string) (PHP_INT_MAX), 'CONTENT_TYPE' => 'multipart/form-data; boundary=x', 'HTTP_REFERER' => 'https://evil.example/'];

    $response = $this->call('POST', route('settings.logo.update').'?next=https://evil.example/', [], [], [], $tooLarge);

    $response->assertRedirect(route('settings.edit', ['upload' => 'too-large']));
    // Checked on the page itself: asserting the session's errors here would use them up before the next request.
    $this->get(route('settings.edit', ['upload' => 'too-large']))->assertRedirect(route('settings.edit'));
    expect($this->get(route('settings.edit'))->getContent())->toContain('<div class="invalid-feedback" data-error-for="logo_file">'.SettingFieldRules::LOGO_MESSAGE.'</div>')
        ->toContain('Please correct the highlighted fields.')
        ->and(settingsRow($this->settings)['logo_path'])->toBe($old);
});

test('only the logo upload is sent back to the page; every other too-large request keeps the framework\'s 413', function () {
    $this->call('POST', '/settings/profile', [], [], [], ['CONTENT_LENGTH' => (string) PHP_INT_MAX])->assertStatus(413);
    $this->call('POST', '/pos', [], [], [], ['CONTENT_LENGTH' => (string) PHP_INT_MAX])->assertStatus(413);
});

test('any other upload value in the address is ignored and never shown', function () {
    $this->get(route('settings.edit', ['upload' => '<script>x</script>']))->assertOk()
        ->assertDontSee('<script>x</script>', false)
        ->assertDontSee(SettingFieldRules::LOGO_MESSAGE.'</div>', false);
});

test('replacing the logo keeps the old file until the new path is committed, then deletes it', function () {
    $old = storeLogo($this->settings, 'jpg');
    $oldExistedWhenSaved = null;
    SystemSetting::saved(function () use (&$oldExistedWhenSaved, $old): void {
        $oldExistedWhenSaved = Brand::logoDisk()->exists($old);
    });

    $this->post(route('settings.logo.update'), ['logo_file' => logoUpload(pngImage(), 'logo.png')])->assertSessionHas('toast.type', 'success');
    $new = settingsRow($this->settings)['logo_path'];

    expect($oldExistedWhenSaved)->toBeTrue()
        ->and($new)->not->toBe($old)
        ->and(brandingFiles())->toBe([$new])
        ->and($this->get(route('branding.logo', ['file' => basename($old)]))->assertNotFound());
});

test('if the save fails after the file was stored, the new file is deleted and the old logo stays', function () {
    $old = storeLogo($this->settings);
    SystemSetting::updating(fn () => throw new RuntimeException('The database went away.'));

    expect(fn () => app(SystemSettingService::class)->replaceLogo($this->organization->id, logoUpload(pngImage(), 'logo.png')))
        ->toThrow(RuntimeException::class, 'The database went away.')
        ->and(settingsRow($this->settings)['logo_path'])->toBe($old)
        ->and(brandingFiles())->toBe([$old]);
});

test('without a settings row the upload is refused and the stored file is deleted; no row is created', function () {
    $this->settings->delete();

    $this->post(route('settings.logo.update'), ['logo_file' => logoUpload(pngImage(), 'logo.png')])
        ->assertRedirect(route('settings.edit'))
        ->assertSessionHas('toast', ['type' => 'error', 'message' => SettingFieldRules::UNAVAILABLE_MESSAGE]);
    $this->delete(route('settings.logo.destroy'))
        ->assertSessionHas('toast', ['type' => 'error', 'message' => SettingFieldRules::UNAVAILABLE_MESSAGE]);

    expect(brandingFiles())->toBe([])
        ->and(SystemSetting::query()->where('organization_id', $this->organization->id)->exists())->toBeFalse();
});

test('storage that refuses the file gives the save-failed message and changes nothing', function () {
    $old = storeLogo($this->settings);
    $disk = Mockery::mock(Filesystem::class);
    $disk->shouldReceive('putFile')->once()->andReturn(false);
    $disk->shouldNotReceive('delete');
    Storage::set(config('branding.disk'), $disk);

    $this->post(route('settings.logo.update'), ['logo_file' => logoUpload(pngImage(), 'logo.png')])
        ->assertSessionHas('toast', ['type' => 'error', 'message' => SettingFieldRules::LOGO_SAVE_FAILED_MESSAGE]);

    expect(settingsRow($this->settings)['logo_path'])->toBe($old);
});

test('an old logo_path outside the organization\'s logo folder is never deleted', function () {
    Brand::logoDisk()->put('elsewhere/keep.png', pngImage());
    $this->settings->forceFill(['logo_path' => 'elsewhere/keep.png'])->save();

    $this->post(route('settings.logo.update'), ['logo_file' => logoUpload(pngImage(), 'logo.png')])->assertSessionHas('toast.type', 'success');

    expect(Brand::logoDisk()->exists('elsewhere/keep.png'))->toBeTrue();
});

test('Remove Logo forgets the logo, deletes its file and the preview shows the initials again', function () {
    $old = storeLogo($this->settings);

    $this->delete(route('settings.logo.destroy'))->assertRedirect(route('settings.edit'))
        ->assertSessionHas('toast', ['type' => 'success', 'message' => 'Logo removed successfully.']);

    expect(settingsRow($this->settings)['logo_path'])->toBeNull()
        ->and(brandingFiles())->toBe([])
        ->and($this->get(route('branding.logo', ['file' => basename($old)]))->assertNotFound())
        ->and($this->get(route('settings.edit'))->getContent())->toContain('<div class="brand-preview"><span>HO</span></div>')
        ->not->toContain('Remove Logo')->not->toContain('id="settingsRemoveLogo"');
});

test('Remove Logo with no logo shows the same toast and writes nothing', function () {
    $before = settingsRow($this->settings);

    $statements = statementsOf(fn () => $this->delete(route('settings.logo.destroy'))->assertSessionHas('toast', ['type' => 'success', 'message' => 'Logo removed successfully.']));

    expect(settingsRow($this->settings))->toBe($before)
        ->and(array_filter($statements, fn (string $sql): bool => preg_match('/^\s*(insert|update|delete)\b/i', $sql) === 1))->toBe([]);
});

test('the Branding card: frozen markup, a real multipart POST, Remove Logo only with a logo, through its own DELETE form', function () {
    $html = $this->get(route('settings.edit'))->getContent();

    expect($html)->toContain('<form class="settings-card" id="settingsBrand" method="POST" action="'.route('settings.logo.update').'" enctype="multipart/form-data" novalidate data-once>')
        ->toContain('<input type="hidden" name="_page_form" value="settings-brand">')
        ->toContain('<h2>Branding</h2>')
        ->toContain('<div class="brand-preview"><span>HO</span></div>')
        ->toContain('<label class="form-label" for="logoFile">Upload or Replace Logo</label>')
        ->toContain('<div class="form-text">PNG, JPG or WEBP up to 1 MB.</div>')
        ->toContain('<div class="settings-actions"><button class="btn btn-primary" type="submit">Save Branding</button></div>')
        ->not->toContain('Remove Logo');

    storeLogo($this->settings);
    $html = $this->get(route('settings.edit'))->getContent();

    expect($html)->toContain('<button class="btn btn-primary" type="submit">Save Branding</button><button class="btn btn-outline-danger" type="submit" form="settingsRemoveLogo">Remove Logo</button>')
        ->toMatch('#<form id="settingsRemoveLogo" method="POST" action="'.preg_quote(route('settings.logo.destroy'), '#').'" hidden data-once>\s*<input type="hidden" name="_token" value="[^"]+"[^>]*>\s*<input type="hidden" name="_method" value="DELETE">\s*</form>#');
});

test('the preview initials and alt text are escaped, multi-byte safe', function () {
    $this->settings->forceFill(['pharmacy_name' => 'éa <b>Pharmacy</b>'])->save();

    expect($this->get(route('settings.edit'))->getContent())->toContain('<div class="brand-preview"><span>ÉA</span></div>');

    storeLogo($this->settings);

    expect($this->get(route('settings.edit'))->getContent())->toContain('alt="éa &lt;b&gt;Pharmacy&lt;/b&gt; logo"');
});

test('another organization\'s logo is never replaced or removed', function () {
    $other = SystemSetting::factory()->for(Organization::factory()->create())->create();
    $otherLogo = storeLogo($other);

    $this->post(route('settings.logo.update'), ['logo_file' => logoUpload(pngImage(), 'logo.png')]);
    $this->delete(route('settings.logo.destroy'));

    expect(settingsRow($other)['logo_path'])->toBe($otherLogo)
        ->and(Brand::logoDisk()->exists($otherLogo))->toBeTrue()
        ->and(settingsRow($this->settings)['logo_path'])->toBeNull();
});

test('an uploaded logo shows on the next page load in the sidebar and on the sign-in pages; after Remove Logo the cross icon is back', function () {
    $this->post(route('settings.logo.update'), ['logo_file' => logoUpload(pngImage(), 'logo.png')])->assertSessionHas('toast.type', 'success');
    $url = e(route('branding.logo', ['file' => basename(settingsRow($this->settings)['logo_path'])]));

    expect($this->get(route('dashboard'))->getContent())->toContain('<span class="brand-mark"><img src="'.$url.'" alt=""></span>');

    $this->delete(route('settings.logo.destroy'))->assertSessionHas('toast.type', 'success');

    expect($this->get(route('dashboard'))->getContent())->toContain('<span class="brand-mark"><i data-lucide="cross" aria-hidden="true"></i></span>')->not->toContain($url);

    $this->post(route('settings.logo.update'), ['logo_file' => logoUpload(pngImage(), 'logo.png')]);
    $url = e(route('branding.logo', ['file' => basename(settingsRow($this->settings)['logo_path'])]));
    auth()->logout();

    expect($this->get(route('login'))->getContent())->toContain('<img class="auth-custom-logo" src="'.$url.'" alt="">')
        ->and($this->get(route('password.request'))->getContent())->toContain('<img class="auth-custom-logo" src="'.$url.'" alt="">');
});
