<?php

use App\Models\Sale;

test('the sidebar links Point of Sale, Sales History and Receipts (L13) for every role', function (string $role) {
    signedInAs($role);

    $html = $this->get(route('dashboard'))->getContent();

    expect($html)->toContain('<a href="'.route('pos.index').'" class="nav-link-item " title="Point of Sale"')
        ->toContain('<a href="'.route('sales.index').'" class="nav-link-item " title="Sales History"')
        ->not->toContain('data-unavailable="Point of Sale"')
        ->toContain('<a href="'.route('receipts.index').'" class="nav-link-item " title="Receipts"')
        ->not->toContain('data-unavailable="Sales History"')
        ->not->toContain('data-unavailable="Receipts"');
})->with(['admin', 'pharmacist', 'cashier']);

test('Point of Sale is active on the POS, and Sales History on the list and on Sale Details', function () {
    [$cashier, $organization, $branch] = signedInAs('cashier');
    $sale = Sale::factory()->create(['organization_id' => $organization->id, 'branch_id' => $branch->id, 'user_id' => $cashier->id]);

    expect($this->get(route('pos.index'))->getContent())->toMatch('#<a href="'.preg_quote(route('pos.index'), '#').'" class="nav-link-item active" title="Point of Sale"\s+aria-current="page"#')
        ->and($this->get(route('sales.index'))->getContent())->toMatch('#<a href="'.preg_quote(route('sales.index'), '#').'" class="nav-link-item active" title="Sales History"\s+aria-current="page"#')
        ->and($this->get(route('sales.show', $sale))->getContent())->toMatch('#<a href="'.preg_quote(route('sales.index'), '#').'" class="nav-link-item active" title="Sales History"\s+aria-current="page"#');
});

test('Receipts is active on the list, the receipt page and the access-denied page, and Sales History is not', function () {
    [$cashier, $organization, $branch] = signedInAs('cashier');
    $own = saleWithReceipt($cashier);
    $colleagues = saleWithReceipt($cashier, by: userWithRole('cashier', $organization, $branch));
    $active = '#<a href="'.preg_quote(route('receipts.index'), '#').'" class="nav-link-item active" title="Receipts"\s+aria-current="page"#';

    foreach ([route('receipts.index'), route('receipts.show', $own), route('receipts.show', $colleagues)] as $url) {
        expect($this->get($url)->getContent())->toMatch($active)->not->toContain('class="nav-link-item active" title="Sales History"');
    }
});

test('the dashboard shortcuts open the new pages', function (string $role, array $links) {
    signedInAs($role);

    $html = $this->get(route('dashboard'))->getContent();

    // A shortcut, a sidebar item or an account menu link (the menu's icon comes before its label).
    foreach ($links as $label => $route) {
        expect($html)->toMatch('#<a href="'.preg_quote(route($route), '#').'"[^>]*>\s*(<span class="quick-action-icon">.*?</span>\s*<span><strong>|<i data-lucide="[^"]+" aria-hidden="true"></i>)?'.preg_quote($label, '#').'#s');
    }
    // Since L19 nothing on any role's dashboard is "not available yet", the Administrator's included.
    expect($html)->not->toContain('data-unavailable');
    // Dashboard figures are real since L16: never a dash, and the sales card is UGX 0 with no sales.
    expect($html)->not->toContain('<strong class="stat-value">—</strong>')->toContain('<strong class="stat-value">UGX 0</strong>');
})->with([
    // View Reports links to the reports since L17A; System Settings (sidebar and account menu) is a link since L19.
    'admin' => ['admin', ['Open POS' => 'pos.index', 'View All Sales' => 'sales.index', 'View Reports' => 'reports.index', 'System Settings' => 'settings.edit']],
    // The prescription links exist since L14, the alert links since L15 (AlertNavigationTest); Reports is a link since
    // L17A and Profile since L18 (ProfileNavigationTest), so nothing on the page is "not available yet" any more.
    'pharmacist' => ['pharmacist', ['Open POS' => 'pos.index', 'View Current Stock' => 'stock.index', 'View All Prescriptions' => 'prescriptions.index', 'Add Prescription' => 'prescriptions.create']],
    // Low Stock has a page since L15 and Profile since L18: nothing is "not available yet" for the Cashier either.
    'cashier' => ['cashier', ['New Sale' => 'pos.index', 'Sales History' => 'sales.index', 'View All Sales' => 'sales.index', 'View Current Stock' => 'stock.index', 'View All Receipts' => 'receipts.index', 'View Receipts' => 'receipts.index']],
]);
