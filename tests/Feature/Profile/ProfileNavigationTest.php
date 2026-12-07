<?php

// The ways into My Profile (L18, plan D27): the sidebar Profile item, the account menu's My Profile and Change Password
// links, and the Users edit form's help text for the Administrator's own account. System Settings is a link since L19.

test('the sidebar Profile item is a link for every role, active on My Profile only', function (string $role) {
    signedInAs($role);
    $link = '<a href="'.route('profile.edit').'" class="nav-link-item ';

    expect($this->get(route('dashboard'))->getContent())->toContain($link.'" title="Profile"')
        ->not->toContain('data-unavailable="Profile"')
        ->and($this->get(route('profile.edit'))->getContent())
        ->toMatch('#'.preg_quote($link, '#').'active" title="Profile"\s+aria-current="page"#');
})->with(['admin', 'pharmacist', 'cashier']);

test('the account menu links My Profile and Change Password for every role', function (string $role) {
    signedInAs($role);

    expect($this->get(route('dashboard'))->getContent())
        ->toContain('<a href="'.route('profile.edit').'" role="menuitem"><i data-lucide="circle-user-round" aria-hidden="true"></i>My Profile</a>')
        ->toContain('<a href="'.route('profile.edit').'#profileSecurity" role="menuitem"><i data-lucide="key-round" aria-hidden="true"></i>Change Password</a>')
        ->not->toContain('data-unavailable="My Profile"')
        ->not->toContain('data-unavailable="Change Password"');
})->with(['admin', 'pharmacist', 'cashier']);

test('System Settings is a link since L19 (plan D28), in the menu and the sidebar, for the Administrator only', function () {
    signedInAs('admin');
    $html = $this->get(route('dashboard'))->getContent();

    expect($html)->toContain('<a href="'.route('settings.edit').'" role="menuitem"><i data-lucide="settings" aria-hidden="true"></i>System Settings</a>')
        ->toContain('<a href="'.route('settings.edit').'" class="nav-link-item " title="System Settings"')
        ->not->toContain('data-unavailable="System Settings"');

    signedInAs('pharmacist');
    expect($this->get(route('dashboard'))->getContent())->not->toContain('System Settings');
});

test('the Users form\'s own-password help text links to the Security section of My Profile', function () {
    signedInAs('admin');

    expect($this->get(route('users.index'))->getContent())
        ->toContain('<div class="form-text" data-password-self hidden>Change your own password from your <a href="'.route('profile.edit').'#profileSecurity">Profile page</a>.</div>');
});
