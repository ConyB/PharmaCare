<?php

// Who may open and change System Settings (L19, plan D28 decision 7; ROLE_PERMISSION_MATRIX.md section 28): the
// Administrator only, on their own organization's row only. Nothing about whose settings it is comes from the request.

use App\Models\Organization;
use App\Models\SystemSetting;

/** Every System Settings route, as [method, route name]. */
function settingsRoutes(): array
{
    return [
        'page' => ['get', 'settings.edit'],
        'profile' => ['put', 'settings.profile.update'],
        'receipt' => ['put', 'settings.receipt.update'],
        'inventory' => ['put', 'settings.inventory.update'],
        'logo upload' => ['post', 'settings.logo.update'],
        'logo remove' => ['delete', 'settings.logo.destroy'],
    ];
}

test('the Administrator opens System Settings, with the no-store headers', function () {
    signedInSettingsAdministrator(['pharmacy_name' => 'Hope Pharmacy']);

    $response = $this->get(route('settings.edit'))->assertOk()
        ->assertSee('<title>System Settings | Hope Pharmacy</title>', false);

    expect($response->headers->get('Cache-Control'))->toContain('no-store');
});

test('the Pharmacist and the Cashier get 403 on every settings route, before the settings row is read', function (string $role) {
    [, $organization] = signedInAs($role);
    SystemSetting::factory()->for($organization)->create();

    foreach (settingsRoutes() as [$method, $name]) {
        if (! Route::has($name)) {
            continue; // the logo routes arrive with the logo upload
        }
        $statements = statementsOf(fn () => $this->{$method}(route($name), ['pharmacy_name' => 'Taken Over', 'expiry_warning_days' => '99'])->assertForbidden());

        expect(collect($statements)->filter(fn (string $sql): bool => str_contains($sql, 'system_settings'))->all())->toBe([]);
    }
    expect(SystemSetting::sole()->pharmacy_name)->not->toBe('Taken Over');
})->with(['pharmacist', 'cashier']);

test('a guest is sent to sign in', function () {
    foreach (settingsRoutes() as [$method, $name]) {
        if (Route::has($name)) {
            $this->{$method}(route($name))->assertRedirect(route('login'));
        }
    }
});

test('posted ownership, currency, logo and low-stock values, or another organization\'s ids, change nothing', function () {
    [, , , $settings] = signedInSettingsAdministrator(['pharmacy_name' => 'Hope Pharmacy', 'default_low_stock_threshold' => null]);
    $other = SystemSetting::factory()->for(Organization::factory()->create())->create(['pharmacy_name' => 'Other Pharmacy']);
    $otherBefore = settingsRow($other);
    $extra = [
        'organization_id' => $other->organization_id, 'id' => $other->id, 'settings_id' => $other->id, 'currency_code' => 'USD',
        'logo_path' => 'logos/'.$other->organization_id.'/x.png', 'default_low_stock_threshold' => '5', 'timezone' => 'UTC',
    ];

    $this->put(route('settings.profile.update'), ['pharmacy_name' => 'Hope Pharmacy Two', ...$extra])->assertRedirect(route('settings.edit'));
    $this->put(route('settings.receipt.update'), ['receipt_footer' => 'Thanks', ...$extra])->assertRedirect(route('settings.edit'));
    $this->put(route('settings.inventory.update'), ['expiry_warning_days' => '45', ...$extra])->assertRedirect(route('settings.edit'));

    $after = settingsRow($settings);
    expect($after['organization_id'])->toBe($settings->organization_id)
        ->and($after['currency_code'])->toBe('UGX')
        ->and($after['logo_path'])->toBeNull()
        ->and($after['default_low_stock_threshold'])->toBeNull()
        ->and([$after['pharmacy_name'], $after['receipt_footer'], $after['expiry_warning_days']])->toBe(['Hope Pharmacy Two', 'Thanks', 45])
        ->and(settingsRow($other))->toBe($otherBefore)
        ->and(SystemSetting::count())->toBe(2);
});

test('one organization\'s Administrator never sees or changes another organization\'s settings', function () {
    $other = SystemSetting::factory()->for(Organization::factory()->create())->create(['pharmacy_name' => 'Other Pharmacy', 'receipt_footer' => 'Other footer']);
    $otherBefore = settingsRow($other);
    signedInSettingsAdministrator(['pharmacy_name' => 'Mine Pharmacy']);

    $this->get(route('settings.edit'))->assertSee('Mine Pharmacy')->assertDontSee('Other Pharmacy')->assertDontSee('Other footer');
    $this->put(route('settings.profile.update'), ['pharmacy_name' => 'Changed']);

    expect(settingsRow($other))->toBe($otherBefore);
});

test('without a settings row the page says so and every save is refused, never creating a row', function () {
    signedInAdministrator();

    $this->get(route('settings.edit'))->assertOk()
        ->assertSee('System settings are not available')
        ->assertDontSee('id="settingsProfile"', false);

    foreach ([
        ['settings.profile.update', ['pharmacy_name' => 'New Pharmacy']],
        ['settings.receipt.update', ['receipt_footer' => 'Thanks']],
        ['settings.inventory.update', ['expiry_warning_days' => '40']],
    ] as [$name, $payload]) {
        $this->put(route($name), $payload)->assertRedirect(route('settings.edit'))
            ->assertSessionHas('toast', ['type' => 'error', 'message' => 'System settings are not available for this organization.']);
    }
    expect(SystemSetting::count())->toBe(0);
});
