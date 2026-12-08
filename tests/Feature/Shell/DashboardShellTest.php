<?php

use App\Enums\RoleCode;
use App\Models\Organization;
use App\Models\SystemSetting;
use App\Support\Navigation;
use Illuminate\Support\Facades\Blade;

test('each role gets its own dashboard', function (string $role, string $heading) {
    [$organization, $branch] = organizationWithMainBranch();

    $this->actingAs(userWithRole($role, $organization, $branch, ['name' => 'Sam Tester']))
        ->get('/dashboard')
        ->assertOk()
        ->assertSee('Welcome back, Sam.')
        ->assertSee($heading)
        ->assertSee('Developed with love')
        ->assertSee('by BaCorn Tech');
})->with([
    ['admin', 'Recent Purchases'],
    ['pharmacist', 'Pending Prescriptions'],
    ['cashier', 'Recent Receipts'],
]);

// Replaces the L3 test "dashboard values are empty: dashes and empty states, no figures" (approved in L16): with no data
// every figure is a real 0 or UGX 0 and every table shows its frozen empty state; a dash never appears.
test('with no data, every figure is 0 or UGX 0 and every table shows its frozen empty state, never a dash', function (string $role, array $zeroCards, array $moneyCards, array $alertCards, array $emptyTitles) {
    [$organization, $branch] = organizationWithMainBranch();

    $html = $this->actingAs(userWithRole($role, $organization, $branch))->get('/dashboard')->getContent();

    expect($html)->not->toContain('<strong class="stat-value">—</strong>')->not->toContain('<strong>— ');
    foreach ($zeroCards as $label) {
        expect($html)->toContain('<span class="stat-label">'.e($label).'</span><strong class="stat-value">0</strong>');
    }
    foreach ($moneyCards as $label) {
        expect($html)->toContain('<span class="stat-label">'.e($label).'</span><strong class="stat-value">UGX 0</strong>');
    }
    foreach ($alertCards as $label) {
        expect($html)->toContain('<strong>0 '.$label.'</strong>');
    }
    foreach ($emptyTitles as $title) {
        expect($html)->toContain('<div class="dashboard-empty"><strong>'.$title.'</strong>');
    }
})->with([
    'admin' => ['admin', ['Active Medicines', 'Saleable Stock', 'Low Stock Medicines', 'Expiring Batches'], ["Today's Sales"],
        ['Expired Batches', 'Out of Stock', 'Low Stock Items', 'Expiring Soon'], ['No recent sales.', 'No recent purchases.', 'No sales yet.']],
    'pharmacist' => ['pharmacist', ['Active Medicines', 'Low Stock Medicines', 'Expiring Batches', 'Pending Prescriptions'], ["Today's Pharmacy Sales"],
        [], ['No urgent expiry alerts.', 'No prescriptions need attention.', 'No stock warnings.', 'No receiving activity.']],
    'cashier' => ['cashier', ['Transactions', 'Receipts Generated', 'Low Stock Awareness'], ["Today's Sales"],
        ['Out of Stock', 'Low Stock Medicines'], ['No recent sales.', 'No recent receipts.']],
]);

test('the sidebar of each role contains exactly the approved items', function (string $role, array $present, array $absent) {
    [$organization, $branch] = organizationWithMainBranch();

    $response = $this->actingAs(userWithRole($role, $organization, $branch))->get('/dashboard');

    foreach ($present as $label) {
        $response->assertSee('<span class="nav-link-label">'.$label.'</span>', false);
    }
    foreach ($absent as $label) {
        $response->assertDontSee('<span class="nav-link-label">'.$label.'</span>', false);
    }
})->with([
    'admin' => ['admin', ['Dashboard', 'Medicines', 'Categories', 'Current Stock', 'Stock Movements', 'Suppliers', 'Purchases', 'Point of Sale', 'Sales History', 'Receipts', 'Prescriptions', 'Customers', 'Low Stock', 'Expiry Alerts', 'Reports', 'Branches', 'Users', 'Profile', 'System Settings'], []],
    'pharmacist' => ['pharmacist', ['Dashboard', 'Medicines', 'Categories', 'Current Stock', 'Stock Movements', 'Suppliers', 'Purchases', 'Point of Sale', 'Prescriptions', 'Customers', 'Reports', 'Profile'], ['Users', 'System Settings', 'Branches', 'Administration']],
    'cashier' => ['cashier', ['Dashboard', 'Point of Sale', 'Sales History', 'Receipts', 'Customers', 'Medicines', 'Current Stock', 'Low Stock', 'Expiry Alerts', 'Profile'], ['Reports', 'Prescriptions', 'Categories', 'Stock Movements', 'Suppliers', 'Purchases', 'Users', 'System Settings', 'Branches']],
]);

test('the sidebar is defined once and matches the matrix per role', function () {
    expect(Navigation::labelsFor(RoleCode::Cashier))->not->toContain('Reports', 'Prescriptions', 'Categories')
        ->and(Navigation::labelsFor(RoleCode::Pharmacist))->toContain('Reports', 'Prescriptions')->not->toContain('Users', 'System Settings')
        ->and(Navigation::labelsFor(RoleCode::Admin))->toContain('Users', 'Branches', 'System Settings');
});

test('every sidebar item is a link since L19: System Settings opens the settings page; no item says "not available yet"', function () {
    [$organization, $branch] = organizationWithMainBranch();

    // Point of Sale and Sales History have pages since L12, Receipts since L13, Prescriptions since L14, the alerts since
    // L15, Reports since L17A, Profile since L18 and System Settings since L19.
    $this->actingAs(userWithRole('admin', $organization, $branch))->get('/dashboard')
        ->assertSee('href="'.route('dashboard').'"', false)
        ->assertSee('<a href="'.route('settings.edit').'" class="nav-link-item " title="System Settings"', false)
        ->assertDontSee('data-unavailable', false)
        ->assertSee('aria-current="page"', false);
});

test('the shared fallback stays for future pages: an item or action without a route is a focusable button that announces itself', function () {
    $item = view('partials.sidebar-item', ['item' => ['label' => 'Future Page', 'icon' => 'sparkles', 'route' => null]])->render();
    $section = Blade::render('<x-dashboard.section title="Soon" action="Future Page" action-label="Open">body</x-dashboard.section>');
    $actions = Blade::render('<x-dashboard.quick-actions :actions="$actions" />', ['actions' => [['label' => 'Future', 'description' => 'Later', 'icon' => 'sparkles', 'page' => 'Future Page']]]);

    expect($item)->toContain('<button type="button" class="nav-link-item" data-unavailable="Future Page" title="Future Page">')
        ->and($section)->toContain('<button type="button" data-unavailable="Future Page">Open')
        ->and($actions)->toContain('<button type="button" class="quick-action " data-unavailable="Future Page">');
});

test('the topbar shows the user, role, and the account menu with logout', function () {
    [$organization, $branch] = organizationWithMainBranch();

    $this->actingAs(userWithRole('pharmacist', $organization, $branch, ['name' => 'Pat Pharmacist']))->get('/dashboard')
        ->assertSee('Pat Pharmacist')
        ->assertSee('Pharmacist')
        ->assertSee('id="logoutButton"', false)
        ->assertDontSee('System Settings');
});

test('the administrator account menu links System Settings', function () {
    [$organization, $branch] = organizationWithMainBranch();

    $this->actingAs(userWithRole('admin', $organization, $branch))->get('/dashboard')
        ->assertSee('<a href="'.route('settings.edit').'" role="menuitem"><i data-lucide="settings" aria-hidden="true"></i>System Settings</a>', false)
        ->assertDontSee('data-unavailable="System Settings"', false);
});

test('the pharmacy name and logo come from system_settings', function () {
    [$organization, $branch] = organizationWithMainBranch();
    SystemSetting::factory()->for($organization)->create(['pharmacy_name' => 'Kampala Care Pharmacy', 'logo_path' => 'logos/k.png']);

    $this->actingAs(userWithRole('cashier', $organization, $branch))->get('/dashboard')
        ->assertSee('Kampala Care Pharmacy')
        ->assertSee('<img src="'.route('branding.logo', ['file' => 'k.png']).'" alt="">', false)
        ->assertDontSee('/storage/', false)
        ->assertSee('<title>Dashboard | Kampala Care Pharmacy</title>', false);
});

test('another organizations settings never appear', function () {
    [$organization, $branch] = organizationWithMainBranch();
    SystemSetting::factory()->for($organization)->create(['pharmacy_name' => 'Mine Pharmacy']);
    SystemSetting::factory()->for(Organization::factory()->create())->create(['pharmacy_name' => 'Other Pharmacy']);

    $this->actingAs(userWithRole('cashier', $organization, $branch))->get('/dashboard')
        ->assertSee('Mine Pharmacy')
        ->assertDontSee('Other Pharmacy');
});

test('the shell has no prototype data or leftover starter content', function () {
    [$organization, $branch] = organizationWithMainBranch();

    $this->actingAs(userWithRole('admin', $organization, $branch))->get('/dashboard')
        ->assertDontSee('mock-data.js')
        ->assertDontSee('Ntinda')
        ->assertDontSee('demo.local')
        ->assertDontSee('Discount');
});

test('a toast flash renders through the shared partial and nothing renders without one', function () {
    [$organization, $branch] = organizationWithMainBranch();
    $user = userWithRole('cashier', $organization, $branch);

    $this->actingAs($user)->withSession(['toast' => ['type' => 'success', 'message' => 'Saved it']])->get('/dashboard')
        ->assertSee("showToast('success', 'Saved it')", false);
});

test('without a toast flash the shared partial renders no toast call', function () {
    [$organization, $branch] = organizationWithMainBranch();

    $this->actingAs(userWithRole('cashier', $organization, $branch))->get('/dashboard')
        ->assertSee('id="toastStack"', false)
        ->assertDontSee('showToast(', false);
});

test('an unknown toast type falls back to info', function () {
    [$organization, $branch] = organizationWithMainBranch();

    $this->actingAs(userWithRole('cashier', $organization, $branch))
        ->withSession(['toast' => ['type' => 'evil"', 'message' => 'x']])->get('/dashboard')
        ->assertSee("showToast('info', 'x')", false);
});

test('the topbar title and page title follow the shell conventions', function () {
    [$organization, $branch] = organizationWithMainBranch();

    $this->actingAs(userWithRole('cashier', $organization, $branch))->get('/dashboard')
        ->assertSee('<title>Dashboard | PharmaCare Pharmacy</title>', false);
});
