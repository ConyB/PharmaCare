<?php

use App\Models\Organization;
use App\Models\SystemSetting;

test('with exactly one organization the guest pages show its name from system_settings', function () {
    $organization = Organization::factory()->create();
    SystemSetting::factory()->for($organization)->create(['pharmacy_name' => 'Kampala Care Pharmacy']);

    $this->get('/login')->assertSee('Kampala Care Pharmacy')->assertDontSee('PharmaCare Pharmacy');
    $this->get('/forgot-password')->assertSee('Kampala Care Pharmacy');
});

test('the logo from system_settings is shown when exactly one organization exists', function () {
    $organization = Organization::factory()->create();
    SystemSetting::factory()->for($organization)->create(['pharmacy_name' => 'Kampala Care Pharmacy', 'logo_path' => 'logos/kampala.png']);

    // Through the app's logo route since L19 (plan D28): a /storage address would be refused for a private disk.
    $this->get('/login')->assertSee('auth-custom-logo', false)
        ->assertSee('src="'.route('branding.logo', ['file' => 'kampala.png']).'"', false)
        ->assertDontSee('/storage/', false);
});

test('with an empty database the default brand is shown', function () {
    $this->get('/login')->assertOk()->assertSee('PharmaCare Pharmacy')->assertDontSee('auth-custom-logo', false);
});

test('with more than one organization the default brand is shown and no tenant name leaks', function () {
    foreach (['Alpha Pharmacy', 'Beta Pharmacy'] as $name) {
        SystemSetting::factory()->for(Organization::factory()->create())->create(['pharmacy_name' => $name, 'logo_path' => 'logos/x.png']);
    }

    $this->get('/login')
        ->assertSee('PharmaCare Pharmacy')
        ->assertDontSee('Alpha Pharmacy')
        ->assertDontSee('Beta Pharmacy')
        ->assertDontSee('auth-custom-logo', false);
});

test('one organization without a settings row uses the default brand', function () {
    Organization::factory()->create();

    $this->get('/login')->assertSee('PharmaCare Pharmacy');
});
