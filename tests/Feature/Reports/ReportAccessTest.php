<?php

use App\Models\Branch;

/** Every report route (L17A, L17B). */
dataset('report routes', ['reports.index', 'reports.sales', 'reports.inventory', 'reports.purchases', 'reports.low-stock', 'reports.expiry', 'reports.movements']);

test('the cashier gets 403 on every report route before any stock, sale, purchase, movement or category is read', function (string $route) {
    signedInAs('cashier');

    // The only branch reads are the active-user middleware checking the cashier's own branch; nothing of a report runs.
    $statements = statementsOf(fn () => $this->get(route($route, ['scope' => 'all', 'period' => 'today']))->assertForbidden());

    expect(collect($statements)->filter(fn (string $sql): bool => preg_match('/`(medicines|medicine_batches|medicine_categories|system_settings|sales|purchases|suppliers|stock_movements|customers)`/', $sql) === 1)->all())->toBe([])
        ->and(collect($statements)->filter(fn (string $sql): bool => str_contains($sql, '`branches`') && ! str_contains($sql, '`branches`.`id` = ?'))->all())->toBe([]);
})->with('report routes');

test('a guest is sent to the sign-in page', function (string $route) {
    $this->get(route($route))->assertRedirect(route('login'));
})->with('report routes');

test('/reports shows the Overview, no longer a redirect (L17B)', function (string $role) {
    signedInAs($role);

    expect($this->get(route('reports.index'))->assertOk()->getContent())
        ->toContain('<div><h1>Reports</h1><p>Review pharmacy performance, inventory and operational activity.</p></div>')
        ->toContain('<span class="stat-label">Sales Revenue</span>');
})->with(['admin', 'pharmacist']);

test('the sidebar Reports item is a link for the administrator and the pharmacist and absent for the cashier', function (string $role, bool $sees) {
    signedInAs($role);

    $html = $this->get(route('dashboard'))->getContent();

    expect($html)->not->toContain('data-unavailable="Reports"');
    $sees
        ? expect($html)->toContain('<a href="'.route('reports.index').'" class="nav-link-item " title="Reports"')
        : expect($html)->not->toContain('<span class="nav-link-label">Reports</span>');
})->with([['admin', true], ['pharmacist', true], ['cashier', false]]);

test('the sidebar Reports item is active on every report page', function (string $route) {
    signedInAs('pharmacist');

    expect($this->followingRedirects()->get(route($route))->getContent())
        ->toMatch('#<a href="'.preg_quote(route('reports.index'), '#').'" class="nav-link-item active" title="Reports"\s+aria-current="page"#');
})->with('report routes');

test('the administrator dashboard View Reports shortcut opens the reports', function () {
    signedInAs('admin');

    expect($this->get(route('dashboard'))->getContent())
        ->toMatch('#<a href="'.preg_quote(route('reports.index'), '#').'" class="quick-action text-decoration-none ">\s*<span class="quick-action-icon">.*?</span>\s*<span><strong>View Reports</strong>#s');
});

test('a pharmacist asking for All Branches gets the assigned branch, like any unknown filter value', function () {
    [, $organization, $branch] = signedInAs('pharmacist');
    Branch::factory()->create(['organization_id' => $organization->id, 'name' => 'Second Branch']);

    $this->get(route('reports.inventory', ['scope' => 'all']))->assertOk()
        ->assertSee('<span><strong>Scope:</strong> '.$branch->name.'</span>', false)
        ->assertDontSee('All Branches')
        ->assertDontSee('Second Branch')
        ->assertSee('<select id="reportScope" class="form-select" disabled><option value="current">Assigned Branch ('.$branch->name.')</option></select>', false);
});

test('the administrator may choose All Branches; it never changes the active branch', function () {
    [, $organization, $branch] = signedInAs('admin');
    Branch::factory()->create(['organization_id' => $organization->id, 'name' => 'Second Branch']);

    $html = $this->get(route('reports.inventory', ['scope' => 'all']))->assertOk()->getContent();

    expect($html)->toContain('<span><strong>Scope:</strong> All Branches</span>')
        ->toContain('<option value="all" selected>All Branches</option>')
        ->and(session('active_branch_id'))->toBeNull();
    // The top bar still shows the active branch selected.
    expect($html)->toContain('<option value="'.$branch->id.'" selected>'.$branch->name.'</option>');
});
