<?php

// System Settings > Pharmacy Profile save (L19, plan D28 decision 1): the frozen rules and messages (FRONTEND_INVENTORY.md
// section 10.11), the address limit (deliberate addition), its own error bag, its own columns only.

use App\Models\SystemSetting;

function profileSettingsPayload(array $overrides = []): array
{
    return ['_page_form' => 'settings-profile', 'pharmacy_name' => 'Hope Pharmacy', 'phone' => '', 'email' => '', 'address' => '', ...$overrides];
}

test('a valid save is cleaned, saved and answered with the frozen toast', function () {
    [, , , $settings] = signedInSettingsAdministrator();

    $this->put(route('settings.profile.update'), profileSettingsPayload([
        'pharmacy_name' => "  Hope \t  Pharmacy\u{00A0}Ltd  ", 'phone' => ' +256 (700) 123-456 ', 'email' => '  Shop@Example.TEST ',
        'address' => "  Plot 9\r\nJinja Road  ",
    ]))->assertRedirect(route('settings.edit'))
        ->assertSessionHas('toast', ['type' => 'success', 'message' => 'Pharmacy profile updated successfully.']);

    $row = settingsRow($settings);
    expect([$row['pharmacy_name'], $row['phone'], $row['email'], $row['address']])
        ->toBe(['Hope Pharmacy Ltd', '+256 (700) 123-456', 'shop@example.test', "Plot 9\nJinja Road"]);
});

test('the email is lower-cased in every alphabet (mb_strtolower, as the frozen toLowerCase)', function () {
    [, , , $settings] = signedInSettingsAdministrator();

    $this->put(route('settings.profile.update'), profileSettingsPayload(['email' => 'ÉLODIE.ΣΟΦΙΑ@ÜBER.TEST']))->assertSessionHasNoErrors();

    expect(settingsRow($settings)['email'])->toBe('élodie.σοφια@über.test');
});

test('empty optional fields are saved as NULL', function () {
    [, , , $settings] = signedInSettingsAdministrator(['phone' => '0700 000000', 'email' => 'a@b.co', 'address' => 'Somewhere']);

    $this->put(route('settings.profile.update'), profileSettingsPayload(['phone' => '  ', 'email' => '', 'address' => " \r\n "]))->assertSessionHasNoErrors();

    $row = settingsRow($settings);
    expect([$row['phone'], $row['email'], $row['address']])->toBe([null, null, null]);
});

test('each refused value gets the frozen message in the profile form\'s own error bag', function (array $overrides, string $field, string $message) {
    [, , , $settings] = signedInSettingsAdministrator(['pharmacy_name' => 'Unchanged Pharmacy']);
    $before = settingsRow($settings);

    $this->put(route('settings.profile.update'), profileSettingsPayload($overrides))
        ->assertRedirect(route('settings.edit'))
        ->assertSessionHasErrorsIn('settingsProfile', [$field => $message]);

    // Only this form's bag: the other forms never show these errors.
    expect(collect(session('errors')->getBags())->filter->any()->keys()->all())->toBe(['settingsProfile'])
        ->and(settingsRow($settings))->toBe($before);
})->with([
    'empty name' => [['pharmacy_name' => ''], 'pharmacy_name', 'Pharmacy name is required.'],
    'spaces only' => [['pharmacy_name' => " \u{00A0} "], 'pharmacy_name', 'Pharmacy name is required.'],
    'name as an array' => [['pharmacy_name' => ['x']], 'pharmacy_name', 'Pharmacy name is required.'],
    'name one over' => [['pharmacy_name' => str_repeat('n', 181)], 'pharmacy_name', 'Pharmacy name must not exceed 180 characters.'],
    'phone letters' => [['phone' => '0700 abc 123'], 'phone', 'Enter a valid phone number.'],
    'phone six digits' => [['phone' => '070 000'], 'phone', 'Enter a valid phone number.'],
    'phone Arabic digits' => [['phone' => '٠٧٠٠١٢٣٤٥٦'], 'phone', 'Enter a valid phone number.'],
    'phone one over' => [['phone' => str_repeat('1', 31)], 'phone', 'Enter a valid phone number.'],
    'email without at' => [['email' => 'shop.example.test'], 'email', 'Enter a valid email address.'],
    'email without dot' => [['email' => 'shop@example'], 'email', 'Enter a valid email address.'],
    'email with a space' => [['email' => 'shop @example.test'], 'email', 'Enter a valid email address.'],
    'email with a non-breaking space' => [['email' => "shop\u{00A0}x@example.test"], 'email', 'Enter a valid email address.'],
    'email one over' => [['email' => str_repeat('e', 141).'@shop.test'], 'email', 'Enter a valid email address.'],
    'address one over' => [['address' => str_repeat('a', 501)], 'address', 'Organization address must not exceed 500 characters.'],
]);

test('the limits are accepted exactly', function () {
    [, , , $settings] = signedInSettingsAdministrator();
    $email = str_repeat('e', 140).'@shop.test';

    $this->put(route('settings.profile.update'), profileSettingsPayload([
        'pharmacy_name' => str_repeat('n', 180), 'phone' => str_repeat('1', 30), 'email' => $email, 'address' => str_repeat('a', 500),
    ]))->assertSessionHasNoErrors();

    $row = settingsRow($settings);
    expect([mb_strlen($row['pharmacy_name']), strlen($row['phone']), strlen($row['email']), mb_strlen($row['address'])])->toBe([180, 30, 150, 500]);
});

test('an address of exactly 500 characters over several lines posted with \r\n is accepted, one more is refused', function () {
    [, , , $settings] = signedInSettingsAdministrator();
    // Five lines of 99 and 4 line breaks = 499 after Text::multiline, plus one character = 500 (504 as posted).
    $address = implode("\r\n", array_fill(0, 5, str_repeat('a', 99))).'b';

    $this->put(route('settings.profile.update'), profileSettingsPayload(['address' => $address]))->assertSessionHasNoErrors();
    expect(settingsRow($settings)['address'])->toBe(str_replace("\r\n", "\n", $address))
        ->and(mb_strlen(settingsRow($settings)['address']))->toBe(500);

    $this->put(route('settings.profile.update'), profileSettingsPayload(['address' => $address.'c']))
        ->assertSessionHasErrorsIn('settingsProfile', ['address' => 'Organization address must not exceed 500 characters.']);
});

test('the frozen email pattern allows what JavaScript allowed', function (string $email) {
    signedInSettingsAdministrator();

    $this->put(route('settings.profile.update'), profileSettingsPayload(['email' => $email]))->assertSessionHasNoErrors();
})->with(['a@b.co', 'a@b@c.de', 'name+tag@sub.example.test', 'ü@ö.ä']);

test('after a failure only the profile form shows its errors and what was typed; the toast is shown', function () {
    signedInSettingsAdministrator(['pharmacy_name' => 'Saved Name', 'receipt_footer' => 'Saved footer', 'expiry_warning_days' => 30]);

    $this->put(route('settings.profile.update'), profileSettingsPayload(['pharmacy_name' => '', 'phone' => 'typed-bad', 'receipt_footer' => 'Not this form']));

    $html = $this->get(route('settings.edit'))->getContent();
    expect($html)->toContain('<input id="settingName" class="form-control  is-invalid " name="pharmacy_name" maxlength="180" value="">')
        ->toContain('<div class="invalid-feedback" data-error-for="pharmacy_name">Pharmacy name is required.</div>')
        ->toContain('value="typed-bad"')
        ->toContain('>Saved footer</textarea>')
        ->not->toContain('Not this form')
        ->toContain('<div class="invalid-feedback" data-error-for="receipt_footer"></div>')
        ->toContain("showToast('error', 'Please correct the highlighted fields.')");
});

test('the save writes only the profile columns: a footer and days changed meanwhile survive', function () {
    [, , , $settings] = signedInSettingsAdministrator(['receipt_footer' => 'Old footer', 'expiry_warning_days' => 30]);
    // Another Administrator saved the other forms after this page was opened.
    $settings->forceFill(['receipt_footer' => 'New footer', 'expiry_warning_days' => 60])->save();

    $this->put(route('settings.profile.update'), profileSettingsPayload(['pharmacy_name' => 'Renamed']));

    $row = settingsRow($settings);
    expect([$row['pharmacy_name'], $row['receipt_footer'], $row['expiry_warning_days']])->toBe(['Renamed', 'New footer', 60]);
});

test('nothing changed: no write at all and the same toast', function () {
    [, , , $settings] = signedInSettingsAdministrator(['pharmacy_name' => 'Hope Pharmacy', 'phone' => null, 'email' => 'a@b.co', 'address' => "Line\nTwo"]);
    $this->travel(5)->minutes();
    $before = settingsRow($settings);

    $statements = statementsOf(fn () => $this->put(route('settings.profile.update'), profileSettingsPayload(['email' => ' A@B.CO ', 'address' => "Line\r\nTwo"]))
        ->assertSessionHas('toast', ['type' => 'success', 'message' => 'Pharmacy profile updated successfully.']));

    expect(collect($statements)->filter(fn (string $sql): bool => str_starts_with(strtolower($sql), 'update'))->all())->toBe([])
        ->and(settingsRow($settings))->toBe($before)
        ->and(SystemSetting::count())->toBe(1);
});
