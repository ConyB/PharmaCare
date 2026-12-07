<?php

// The ways into System Settings (L19, plan D28): the sidebar item and the account menu link, the Administrator's only.
// It was the last "not available yet" item of the shell.

test('the sidebar System Settings item is a link, active with aria-current on the settings page only', function () {
    signedInSettingsAdministrator();
    $link = '<a href="'.route('settings.edit').'" class="nav-link-item ';

    expect($this->get(route('dashboard'))->getContent())->toContain($link.'" title="System Settings"')
        ->and($this->get(route('settings.edit'))->getContent())
        ->toMatch('#'.preg_quote($link, '#').'active" title="System Settings"\s+aria-current="page"#')
        ->toContain('<span class="topbar-context-title" id="topbarTitle">System Settings</span>');
});

test('the Pharmacist and the Cashier have no System Settings item or menu link', function (string $role) {
    signedInAs($role);

    expect($this->get(route('dashboard'))->getContent())->not->toContain('System Settings')->not->toContain('href="'.route('settings.edit').'"');
})->with(['pharmacist', 'cashier']);

test('no page of the Administrator\'s shell says "not available yet" any more', function () {
    signedInSettingsAdministrator();

    foreach (['dashboard', 'settings.edit', 'profile.edit', 'reports.index'] as $page) {
        expect($this->get(route($page))->getContent())->not->toContain('data-unavailable');
    }
});
