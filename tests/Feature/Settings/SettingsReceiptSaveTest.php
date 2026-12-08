<?php

// System Settings > Receipt Settings save (L19, plan D28 decision 1): header and footer, optional, line breaks kept, at
// most 300 characters each (the frozen maxlength), counted after the line breaks are made single "\n".

function receiptSettingsPayload(array $overrides = []): array
{
    return ['_page_form' => 'settings-receipt', 'receipt_header' => '', 'receipt_footer' => '', ...$overrides];
}

test('header and footer are saved trimmed with their line breaks, and the frozen toast is shown', function () {
    [, , , $settings] = signedInSettingsAdministrator();

    $this->put(route('settings.receipt.update'), receiptSettingsPayload(['receipt_header' => "  Plot 9\r\nJinja Road  ", 'receipt_footer' => "Thank you\r\n\r\nCome again "]))
        ->assertRedirect(route('settings.edit'))
        ->assertSessionHas('toast', ['type' => 'success', 'message' => 'Receipt settings updated successfully.']);

    $row = settingsRow($settings);
    expect([$row['receipt_header'], $row['receipt_footer']])->toBe(["Plot 9\nJinja Road", "Thank you\n\nCome again"]);
});

test('empty header and footer are saved as NULL', function () {
    [, , , $settings] = signedInSettingsAdministrator(['receipt_header' => 'Old', 'receipt_footer' => 'Old']);

    $this->put(route('settings.receipt.update'), receiptSettingsPayload(['receipt_header' => " \r\n ", 'receipt_footer' => '']))->assertSessionHasNoErrors();

    $row = settingsRow($settings);
    expect([$row['receipt_header'], $row['receipt_footer']])->toBe([null, null]);
});

test('exactly 300 characters over several lines posted with \r\n are accepted; one more is refused in the receipt bag', function (string $field, string $message) {
    [, , , $settings] = signedInSettingsAdministrator();
    // Three lines of 99 and 2 line breaks = 299 after Text::multiline, plus one character = 300 (302 as posted).
    $text = implode("\r\n", array_fill(0, 3, str_repeat('r', 99))).'s';

    $this->put(route('settings.receipt.update'), receiptSettingsPayload([$field => $text]))->assertSessionHasNoErrors();
    expect(mb_strlen(settingsRow($settings)[$field]))->toBe(300);

    $this->put(route('settings.receipt.update'), receiptSettingsPayload([$field => $text.'t']))
        ->assertSessionHasErrorsIn('settingsReceipt', [$field => $message]);
    expect(collect(session('errors')->getBags())->filter->any()->keys()->all())->toBe(['settingsReceipt'])
        ->and(mb_strlen(settingsRow($settings)[$field]))->toBe(300);
})->with([
    'header' => ['receipt_header', 'Receipt header must not exceed 300 characters.'],
    'footer' => ['receipt_footer', 'Receipt footer must not exceed 300 characters.'],
]);

test('a value that is not text is refused with the length message', function () {
    signedInSettingsAdministrator();

    $this->put(route('settings.receipt.update'), receiptSettingsPayload(['receipt_footer' => ['x']]))
        ->assertSessionHasErrorsIn('settingsReceipt', ['receipt_footer' => 'Receipt footer must not exceed 300 characters.']);
});

test('the save writes only the receipt columns: a name changed meanwhile survives', function () {
    [, , , $settings] = signedInSettingsAdministrator(['pharmacy_name' => 'Old Name']);
    $settings->forceFill(['pharmacy_name' => 'New Name'])->save();

    $this->put(route('settings.receipt.update'), receiptSettingsPayload(['receipt_footer' => 'Thanks']));

    $row = settingsRow($settings);
    expect([$row['pharmacy_name'], $row['receipt_footer']])->toBe(['New Name', 'Thanks']);
});

test('nothing changed: no write and the same toast', function () {
    [, , , $settings] = signedInSettingsAdministrator(['receipt_header' => "A\nB", 'receipt_footer' => null]);
    $before = settingsRow($settings);

    $statements = statementsOf(fn () => $this->put(route('settings.receipt.update'), receiptSettingsPayload(['receipt_header' => "A\r\nB "]))
        ->assertSessionHas('toast', ['type' => 'success', 'message' => 'Receipt settings updated successfully.']));

    expect(collect($statements)->filter(fn (string $sql): bool => str_starts_with(strtolower($sql), 'update'))->all())->toBe([])
        ->and(settingsRow($settings))->toBe($before);
});
