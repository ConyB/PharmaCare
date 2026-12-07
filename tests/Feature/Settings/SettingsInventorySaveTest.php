<?php

// System Settings > Inventory & Expiry save (L19, plan D28 decision 1): a whole number from 1 to 365, one frozen message
// for every wrong value.

function inventorySettingsPayload(mixed $days): array
{
    return ['_page_form' => 'settings-inventory', 'expiry_warning_days' => $days];
}

test('a whole number from 1 to 365 is saved with the frozen toast', function (string $posted, int $saved) {
    [, , , $settings] = signedInSettingsAdministrator(['expiry_warning_days' => 30]);

    $this->put(route('settings.inventory.update'), inventorySettingsPayload($posted))
        ->assertRedirect(route('settings.edit'))
        ->assertSessionHas('toast', ['type' => 'success', 'message' => 'Inventory settings updated successfully.']);

    expect(settingsRow($settings)['expiry_warning_days'])->toBe($saved);
})->with([
    'the lowest' => ['1', 1],
    'the highest' => ['365', 365],
    'a leading zero, as Number("060")' => ['060', 60],
    'spaces around' => [' 45 ', 45],
]);

test('every wrong value gets the one frozen message in the inventory bag and saves nothing', function (mixed $posted) {
    [, , , $settings] = signedInSettingsAdministrator(['expiry_warning_days' => 30]);

    $this->put(route('settings.inventory.update'), inventorySettingsPayload($posted))
        ->assertRedirect(route('settings.edit'))
        ->assertSessionHasErrorsIn('settingsInventory', ['expiry_warning_days' => 'Enter a whole number from 1 to 365.']);

    expect(collect(session('errors')->getBags())->filter->any()->keys()->all())->toBe(['settingsInventory'])
        ->and(settingsRow($settings)['expiry_warning_days'])->toBe(30);
})->with([
    'empty' => [''],
    'spaces' => ['   '],
    'zero' => ['0'],
    'negative' => ['-1'],
    'decimal' => ['30.5'],
    'exponent' => ['1e2'],
    'plus sign' => ['+5'],
    'text' => ['thirty'],
    'one over' => ['366'],
    'huge' => ['99999999999999999999'],
    'an array' => [['30']],
    'missing' => [null],
]);

test('after a failure only the inventory field shows the error and the typed value', function () {
    signedInSettingsAdministrator(['expiry_warning_days' => 30, 'pharmacy_name' => 'Saved Name']);

    $this->put(route('settings.inventory.update'), inventorySettingsPayload('0'));

    expect($this->get(route('settings.edit'))->getContent())
        ->toContain('name="expiry_warning_days" type="number" min="1" max="365" step="1" value="0">')
        ->toContain('<div class="invalid-feedback" data-error-for="expiry_warning_days">Enter a whole number from 1 to 365.</div>')
        ->toContain('value="Saved Name"')
        ->toContain('<div class="invalid-feedback" data-error-for="pharmacy_name"></div>');
});

test('nothing changed: no write and the same toast', function () {
    [, , , $settings] = signedInSettingsAdministrator(['expiry_warning_days' => 30]);
    $before = settingsRow($settings);

    $statements = statementsOf(fn () => $this->put(route('settings.inventory.update'), inventorySettingsPayload('30'))
        ->assertSessionHas('toast', ['type' => 'success', 'message' => 'Inventory settings updated successfully.']));

    expect(collect($statements)->filter(fn (string $sql): bool => str_starts_with(strtolower($sql), 'update'))->all())->toBe([])
        ->and(settingsRow($settings))->toBe($before);
});
