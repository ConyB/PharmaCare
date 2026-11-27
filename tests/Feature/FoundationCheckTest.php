<?php

test('foundation check page loads the frozen assets through asset()', function () {
    $response = $this->get(route('foundation.check'));

    $response->assertOk();
    $response->assertSee(asset('assets/vendor/bootstrap/bootstrap.min.css'), false);
    $response->assertSee(asset('assets/css/app.css'), false);
    $response->assertSee(asset('assets/css/components.css'), false);
    $response->assertSee(asset('assets/vendor/lucide/lucide.min.js'), false);
});

test('every asset the foundation check page references exists in public', function () {
    $paths = [
        'assets/vendor/bootstrap/bootstrap.min.css',
        'assets/css/app.css',
        'assets/css/components.css',
        'assets/vendor/lucide/lucide.min.js',
        'assets/images/JOCINA_logo.png',
    ];

    foreach ($paths as $path) {
        expect(file_exists(public_path($path)))->toBeTrue($path);
    }
});

test('foundation check page does not include the prototype scripts', function () {
    $this->get(route('foundation.check'))
        ->assertDontSee('assets/js/mock-data.js', false)
        ->assertDontSee('PharmaCareState', false);
});

test('application timezone is Africa/Kampala', function () {
    expect(config('app.timezone'))->toBe('Africa/Kampala');
});
