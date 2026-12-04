<?php

use App\Models\Medicine;

test('the administrator\'s Operational Alerts cards open the alert pages with the frozen status filter', function () {
    signedInAs('admin');

    $html = $this->get(route('dashboard'))->getContent();

    foreach ([
        'Expired Batches' => route('alerts.expiry', ['status' => 'Expired']),
        'Out of Stock' => route('alerts.low-stock', ['status' => 'Out of Stock']),
        'Low Stock Items' => route('alerts.low-stock', ['status' => 'Low Stock']),
        'Expiring Soon' => route('alerts.expiry', ['status' => 'Expiring Soon']),
    ] as $label => $url) {
        expect($html)->toMatch('#<strong>0 '.preg_quote($label, '#').'</strong>.*?</div>\s*<a href="'.preg_quote(e($url), '#').'" aria-label="View '.preg_quote($label, '#').'">View</a>#s');
    }
    // Real figures since L16 (0 with no stock), and no alert button is left "not available".
    expect($html)->not->toContain('data-unavailable="Expiry Alerts"')->not->toContain('data-unavailable="Low Stock"')
        ->toContain('<strong>0 Expired Batches</strong>');
});

test('the pharmacist\'s Expiry Alerts section, quick action and Low Stock section open the alert pages', function () {
    signedInAs('pharmacist');

    $html = $this->get(route('dashboard'))->getContent();

    expect($html)->toContain('<a href="'.route('alerts.expiry').'">View All Expiry Alerts<i data-lucide="arrow-up-right" aria-hidden="true"></i></a>')
        ->toContain('<a href="'.route('alerts.low-stock').'">View Low Stock<i data-lucide="arrow-up-right" aria-hidden="true"></i></a>')
        ->toMatch('#<a href="'.preg_quote(route('alerts.expiry'), '#').'" class="quick-action text-decoration-none ">\s*<span class="quick-action-icon"><i data-lucide="calendar-clock" aria-hidden="true"></i></span>\s*<span><strong>Expiry Alerts</strong>#')
        ->not->toContain('data-unavailable="Expiry Alerts"')->not->toContain('data-unavailable="Low Stock"')
        ->not->toContain('<strong class="stat-value">—</strong>')->toContain('<strong class="stat-value">0</strong>');
});

test('both of the cashier\'s Stock Awareness cards open Current Stock without a filter, as frozen', function () {
    signedInAs('cashier');

    $html = $this->get(route('dashboard'))->getContent();

    foreach (['Out of Stock', 'Low Stock Medicines'] as $label) {
        expect($html)->toMatch('#<strong>0 '.preg_quote($label, '#').'</strong>.*?</div>\s*<a href="'.preg_quote(route('stock.index'), '#').'" aria-label="View '.preg_quote($label, '#').'">View</a>#s');
    }
    expect($html)->not->toContain('data-unavailable="Current Stock"')->not->toContain(route('alerts.low-stock').'?');
});

test('a dashboard card link lands on the filtered alert page', function () {
    [, $organization, $branch] = signedInAs('admin');
    Medicine::factory()->create(['organization_id' => $organization->id, 'name' => 'Dash Out']);
    $low = Medicine::factory()->create(['organization_id' => $organization->id, 'name' => 'Dash Low', 'reorder_level' => 10]);
    stockBatch($low, $branch, 2, '2027-01-01');

    preg_match('#<a href="([^"]+)" aria-label="View Out of Stock">#', $this->get(route('dashboard'))->getContent(), $link);

    $this->get(html_entity_decode($link[1]))->assertSee('Dash Out')->assertDontSee('Dash Low')
        ->assertSee('<option value="Out of Stock" selected>Out of Stock</option>', false);
});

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
