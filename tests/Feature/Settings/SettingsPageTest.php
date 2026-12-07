<?php

// The System Settings page (L19, plan D28 decision 1): the frozen settings.js render() markup, filled from the
// organization's settings row, every value escaped.

test('the page has the frozen heading, breadcrumb and the forms with their labels, help texts and buttons', function () {
    signedInSettingsAdministrator();

    $html = $this->get(route('settings.edit'))->getContent();

    expect($html)->toContain('<header class="page-heading">')
        ->toContain('<li class="breadcrumb-item active" aria-current="page">System Settings</li>')
        ->toContain('<h1>System Settings</h1>')
        ->toContain('<p>Manage organization-wide pharmacy identity, receipt branding and inventory preferences.</p>')
        ->toContain('<div class="settings-grid">')
        ->toContain('<form class="settings-card" id="settingsProfile" method="POST" action="'.route('settings.profile.update').'" novalidate data-once>')
        ->toContain('<form class="settings-card" id="settingsReceipt" method="POST" action="'.route('settings.receipt.update').'" novalidate data-once>')
        ->toContain('<form class="settings-card" id="settingsInventory" method="POST" action="'.route('settings.inventory.update').'" novalidate data-once>')
        ->toContain('<h2>Pharmacy Profile</h2>')->toContain('<h2>Receipt Settings</h2>')->toContain('<h2>Inventory &amp; Expiry</h2>')
        ->toContain('<label class="form-label" for="settingName">Pharmacy Name *</label>')
        ->toContain('<label class="form-label" for="settingPhone">Phone</label>')
        ->toContain('<label class="form-label" for="settingEmail">Email</label>')
        ->toContain('<label class="form-label" for="settingAddress">Organization Address</label>')
        ->toContain('<label class="form-label" for="receiptHeader">Receipt Header</label>')
        ->toContain('<label class="form-label mt-3" for="receiptFooter">Receipt Footer</label>')
        ->toContain('<label class="form-label" for="expiryWarningDays">Expiry Warning Days *</label>')
        ->toContain('<div class="form-text">Used by dashboard, alerts and expiry reports. Expired stock remains non-saleable.</div>')
        ->toContain('<button class="btn btn-primary" type="submit">Save Pharmacy Profile</button>')
        ->toContain('<button class="btn btn-primary" type="submit">Save Receipt Settings</button>')
        ->toContain('<button class="btn btn-primary" type="submit">Save Inventory Settings</button>')
        ->toContain('<script src="'.asset('assets/js/settings-page.js').'"></script>')
        ->not->toContain('assets/js/settings.js');
});

test('the fields keep the frozen ids and types, post snake_case names and carry the server limits', function () {
    signedInSettingsAdministrator(['expiry_warning_days' => 30]);

    $html = $this->get(route('settings.edit'))->getContent();

    expect($html)->toMatch('#<input id="settingName" class="form-control\s*" name="pharmacy_name" maxlength="180" value="#')
        ->toMatch('#<input id="settingPhone" class="form-control\s*" name="phone" maxlength="30" value=""#')
        ->toMatch('#<input id="settingEmail" class="form-control\s*" name="email" type="email" maxlength="150" value=""#')
        ->toMatch('#<textarea id="settingAddress" class="form-control\s*" name="address" rows="2" maxlength="500"></textarea>#')
        ->toMatch('#<textarea id="receiptHeader" class="form-control\s*" name="receipt_header" maxlength="300" rows="2"></textarea>#')
        ->toMatch('#<textarea id="receiptFooter" class="form-control\s*" name="receipt_footer" maxlength="300" rows="2"></textarea>#')
        ->toMatch('#<input id="expiryWarningDays" class="form-control\s*" name="expiry_warning_days" type="number" min="1" max="365" step="1" value="30">#');
    foreach (['pharmacy_name', 'phone', 'email', 'address', 'receipt_header', 'receipt_footer', 'expiry_warning_days'] as $field) {
        expect($html)->toContain('<div class="invalid-feedback" data-error-for="'.$field.'"></div>');
    }
});

test('the currency is shown read-only as UGX and is never posted', function () {
    signedInSettingsAdministrator(['currency_code' => 'UGX']);

    expect($this->get(route('settings.edit'))->getContent())
        ->toContain('<label class="form-label">Currency</label><input class="form-control" value="UGX" readonly><div class="form-text">UGX is fixed for this MVP; no conversion is performed.</div>')
        ->not->toContain('name="currency_code"')
        ->not->toContain('name="currency"');
});

test('no organization or settings id appears in an address, a field or a data attribute', function () {
    [, $organization, , $settings] = signedInSettingsAdministrator();

    $html = $this->get(route('settings.edit'))->getContent();
    preg_match_all('#<form[^>]*id="settings[^"]+"[^>]*>.*?</form>#s', $html, $forms);

    expect($forms[0])->toHaveCount(3);
    foreach ($forms[0] as $form) {
        expect($form)->not->toContain('organization_id')->not->toContain('settings_id')
            ->not->toMatch('#name="id"#')->not->toMatch('#action="[^"]*/'.$organization->id.'"#')->not->toMatch('#action="[^"]*/'.$settings->id.'"#');
    }
});

test('saved values are shown, line breaks kept, and every value is escaped', function () {
    signedInSettingsAdministrator([
        'pharmacy_name' => '<script>alert(1)</script> & "Hope" \'s',
        'phone' => '+256 700 000 000', 'email' => 'shop@example.test',
        'address' => "Plot 9\n<i>Jinja Road</i>",
        'receipt_header' => "Line one\nLine <u>two</u>",
        'receipt_footer' => '<b>Thank you</b>',
    ]);

    $html = $this->get(route('settings.edit'))->getContent();

    expect($html)->toContain('value="&lt;script&gt;alert(1)&lt;/script&gt; &amp; &quot;Hope&quot; &#039;s"')
        ->not->toContain('<script>alert(1)</script>')
        ->toContain('value="+256 700 000 000"')->toContain('value="shop@example.test"')
        ->toContain(">Plot 9\n&lt;i&gt;Jinja Road&lt;/i&gt;</textarea>")
        ->toContain(">Line one\nLine &lt;u&gt;two&lt;/u&gt;</textarea>")
        ->toContain('>&lt;b&gt;Thank you&lt;/b&gt;</textarea>')
        ->not->toContain('<b>Thank you</b>');
});
