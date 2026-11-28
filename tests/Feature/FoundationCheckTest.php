<?php

// The temporary /foundation-check page was replaced in L3 by the developer-only component preview
// (local and testing), which extends the real shell. The asset and timezone checks stay.

test('component preview page loads the frozen assets through asset()', function () {
    [$organization, $branch] = organizationWithMainBranch();

    $response = $this->actingAs(userWithRole('admin', $organization, $branch))->get(route('preview.components'));

    $response->assertOk();
    $response->assertSee(asset('assets/vendor/bootstrap/bootstrap.min.css'), false);
    $response->assertSee(asset('assets/css/app.css'), false);
    $response->assertSee(asset('assets/css/components.css'), false);
    $response->assertSee(asset('assets/vendor/lucide/lucide.min.js'), false);
    $response->assertSee(asset('assets/js/forms.js'), false);
});

test('every asset the shell references exists in public', function () {
    $paths = [
        'assets/vendor/bootstrap/bootstrap.min.css',
        'assets/vendor/bootstrap/bootstrap.bundle.min.js',
        'assets/css/app.css',
        'assets/css/components.css',
        'assets/css/responsive.css',
        'assets/css/shell.css',
        'assets/js/components.js',
        'assets/js/shell.js',
        'assets/js/forms.js',
        'assets/vendor/lucide/lucide.min.js',
        'assets/images/JOCINA_logo.png',
    ];

    foreach ($paths as $path) {
        expect(file_exists(public_path($path)))->toBeTrue($path);
    }
});

test('component preview page does not include the prototype scripts', function () {
    [$organization, $branch] = organizationWithMainBranch();

    $this->actingAs(userWithRole('admin', $organization, $branch))->get(route('preview.components'))
        ->assertDontSee('assets/js/mock-data.js', false)
        ->assertDontSee('PharmaCareState', false);
});

test('application timezone is Africa/Kampala', function () {
    expect(config('app.timezone'))->toBe('Africa/Kampala');
});
