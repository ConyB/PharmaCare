<?php

test('the sidebar links Low Stock and Expiry Alerts for every role, each active on its own page only', function (string $role) {
    signedInAs($role);

    $dashboard = $this->get(route('dashboard'))->getContent();
    $lowStock = $this->get(route('alerts.low-stock'))->getContent();
    $expiry = $this->get(route('alerts.expiry'))->getContent();

    expect($dashboard)->toContain('<a href="'.route('alerts.low-stock').'" class="nav-link-item " title="Low Stock"')
        ->toContain('<a href="'.route('alerts.expiry').'" class="nav-link-item " title="Expiry Alerts"')
        ->not->toContain('class="nav-link-item" data-unavailable="Low Stock"')
        ->not->toContain('class="nav-link-item" data-unavailable="Expiry Alerts"')
        ->and($lowStock)->toMatch('#<a href="'.preg_quote(route('alerts.low-stock'), '#').'" class="nav-link-item active" title="Low Stock"\s+aria-current="page"#')
        ->toContain('<a href="'.route('alerts.expiry').'" class="nav-link-item " title="Expiry Alerts"')
        ->not->toContain('class="nav-link-item active" title="Current Stock"')
        ->toContain('<span class="topbar-context-title" id="topbarTitle">Low Stock Alerts</span>')
        ->and($expiry)->toMatch('#<a href="'.preg_quote(route('alerts.expiry'), '#').'" class="nav-link-item active" title="Expiry Alerts"\s+aria-current="page"#')
        ->toContain('<a href="'.route('alerts.low-stock').'" class="nav-link-item " title="Low Stock"')
        ->toContain('<span class="topbar-context-title" id="topbarTitle">Expiry Alerts</span>');
})->with(['admin', 'pharmacist', 'cashier']);
