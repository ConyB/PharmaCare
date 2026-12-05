<?php

use App\Models\MedicineCategory;
use App\Models\Organization;
use App\Models\SystemSetting;
use Illuminate\Support\Carbon;

/** The frozen tabs in the frozen order (reports.js), with their routes. */
function reportTabs(): array
{
    return [
        'Overview' => 'reports.index',
        'Sales Report' => 'reports.sales',
        'Inventory Report' => 'reports.inventory',
        'Purchases Report' => 'reports.purchases',
        'Low Stock Report' => 'reports.low-stock',
        'Expiry Report' => 'reports.expiry',
        'Stock Movement Report' => 'reports.movements',
    ];
}

test('both roles see the seven frozen tabs in order, every one a link to its report (L17B)', function (string $role) {
    signedInAs($role);

    $html = $this->get(route('reports.inventory'))->assertOk()->getContent();

    preg_match('#<nav class="report-tabs" aria-label="Report type">(.*?)</nav>#s', $html, $nav);
    preg_match_all('#<(?:a|button)[^>]*class="report-tab[^"]*"[^>]*>\s*<i[^>]*></i>([^<]+)</(?:a|button)>#', $nav[1], $labels);
    expect($labels[1])->toBe(array_keys(reportTabs()))
        ->and($nav[1])->not->toContain('data-unavailable')->not->toContain('<button');

    foreach (reportTabs() as $route) {
        expect($nav[1])->toContain('href="'.route($route).'"');
    }
    expect($nav[1])->toMatch('#<a class="report-tab text-decoration-none is-active" href="'.preg_quote(route('reports.inventory'), '#').'" aria-current="page">#');
})->with(['admin', 'pharmacist']);

test('the heading, the page title and the toolbar are the frozen ones; Export CSV is not available yet and Print Report prints', function () {
    [, $organization] = signedInAs('admin');
    SystemSetting::factory()->for($organization)->create(['pharmacy_name' => 'Kampala Care Pharmacy']);

    $html = $this->get(route('reports.inventory'))->assertOk()->getContent();

    expect($html)->toContain('<title>Reports | Kampala Care Pharmacy</title>')
        ->toContain('<div><h1>Inventory Report</h1><p>Review physical and saleable inventory by branch.</p></div>')
        // The frozen heading button back to the Overview (a link since L17B).
        ->toContain('<a class="btn btn-outline-primary" href="'.route('reports.index').'"><i data-lucide="layout-grid" aria-hidden="true"></i>Reports Overview</a>')
        ->toContain('<form class="report-toolbar" method="GET" action="'.route('reports.inventory').'" aria-label="Inventory Report filters">')
        ->toContain('<label class="form-label">Report Date</label><input class="form-control" value="As of today" disabled>')
        ->toContain('placeholder="Search this report"')
        ->toContain('<option value="all">All Categories</option>')
        ->toContain('<label class="form-label" for="reportStatus">Stock Status</label>')
        ->toMatch('#<option value="all">All Statuses</option>\s*<option value="In Stock"\s*>In Stock</option>\s*<option value="Low Stock"\s*>Low Stock</option>\s*<option value="Out of Stock"\s*>Out of Stock</option>#')
        ->toContain('<button type="submit" class="btn btn-outline-primary"><i data-lucide="search" aria-hidden="true"></i>Search</button>')
        ->toContain('<a class="btn btn-outline-primary" href="'.route('reports.inventory').'"><i data-lucide="rotate-ccw" aria-hidden="true"></i>Reset</a>')
        ->toContain('<button type="button" class="btn btn-outline-primary" data-unavailable="Export CSV" aria-disabled="true">')
        ->toContain('<button type="button" class="btn btn-primary" data-report-action="print">')
        ->toContain('assets/js/report-print.js')
        ->toContain('assets/css/reports.css');
});

test('the administrator chooses the scope; the pharmacist sees the frozen disabled assigned-branch select', function () {
    [, $organization, $branch] = signedInAs('admin');

    expect($this->get(route('reports.inventory'))->getContent())
        ->toMatch('#<select id="reportScope" class="form-select" name="scope" data-auto-submit>\s*<option value="current">Current Branch \('.preg_quote($branch->name, '#').'\)</option>\s*<option value="all" >All Branches</option>#');

    $this->actingAs(userWithRole('pharmacist', $organization, $branch));
    expect($this->get(route('reports.inventory'))->getContent())
        ->toContain('<select id="reportScope" class="form-select" disabled><option value="current">Assigned Branch ('.$branch->name.')</option></select>')
        ->not->toContain('name="scope"');
});

test('the tabs keep the All Branches scope; Reset goes back to the plain report', function () {
    signedInAs('admin');

    $html = $this->get(route('reports.inventory', ['scope' => 'all', 'search' => 'abc']))->getContent();

    expect($html)->toContain('href="'.route('reports.inventory', ['scope' => 'all']).'"')
        ->toContain('<a class="btn btn-outline-primary" href="'.route('reports.inventory').'">')
        ->toContain('value="abc"');
});

test('the category filter lists only the organization\'s categories', function () {
    [, $organization] = signedInAs('pharmacist');
    $mine = MedicineCategory::factory()->create(['organization_id' => $organization->id, 'name' => 'Mine Category']);
    MedicineCategory::factory()->create(['organization_id' => Organization::factory()->create()->id, 'name' => 'Other Category']);

    $this->get(route('reports.inventory', ['category' => $mine->id]))
        ->assertSee('<option value="'.$mine->id.'" selected>Mine Category</option>', false)
        ->assertDontSee('Other Category');
});

test('the print header and footer show the pharmacy, the report, the scope, the Kampala date and the time generated', function () {
    // 01:30 in Africa/Kampala is still the previous day in UTC: "As of" must be the Kampala day.
    $this->travelTo(Carbon::parse('2026-06-15 01:30:00', 'Africa/Kampala'));
    [, $organization, $branch] = signedInAs('admin');
    SystemSetting::factory()->for($organization)->create(['pharmacy_name' => 'Kampala Care Pharmacy']);

    $current = $this->get(route('reports.inventory'))->getContent();
    $all = $this->get(route('reports.inventory', ['scope' => 'all']))->getContent();

    expect($current)->toContain('<div><h2>Kampala Care Pharmacy · Inventory Report</h2><p>Operational reporting for one pharmacy organization.</p></div>')
        ->toContain('<span><strong>Scope:</strong> '.$branch->name.'</span>')
        ->toContain('<span><strong>As of:</strong> 15 Jun 2026</span>')
        ->toContain('<span><strong>Generated:</strong> 15 Jun 2026 1:30 AM</span>')
        ->toContain('<footer class="report-print-footer">Kampala Care Pharmacy · Generated operational report</footer>')
        ->and($all)->toContain('<span><strong>Scope:</strong> All Branches</span>');
});

test('without a settings row the default pharmacy name is printed, never another organization\'s', function () {
    signedInAs('pharmacist');
    SystemSetting::factory()->for(Organization::factory()->create())->create(['pharmacy_name' => 'Other Pharmacy']);

    $this->get(route('reports.inventory'))
        ->assertSee('PharmaCare Pharmacy · Inventory Report')
        ->assertDontSee('Other Pharmacy');
});
