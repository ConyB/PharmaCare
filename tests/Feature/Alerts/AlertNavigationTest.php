<?php

test('the sidebar links Low Stock for every role, active on its own page only', function (string $role) {
    signedInAs($role);

    $dashboard = $this->get(route('dashboard'))->getContent();
    $page = $this->get(route('alerts.low-stock'))->getContent();

    expect($dashboard)->toContain('<a href="'.route('alerts.low-stock').'" class="nav-link-item " title="Low Stock"')
        ->not->toContain('class="nav-link-item" data-unavailable="Low Stock"')
        ->and($page)->toMatch('#<a href="'.preg_quote(route('alerts.low-stock'), '#').'" class="nav-link-item active" title="Low Stock"\s+aria-current="page"#')
        ->not->toContain('class="nav-link-item active" title="Current Stock"')
        ->toContain('<span class="topbar-context-title" id="topbarTitle">Low Stock Alerts</span>');
})->with(['admin', 'pharmacist', 'cashier']);
