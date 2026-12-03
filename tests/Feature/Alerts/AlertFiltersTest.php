<?php

use App\Models\Medicine;
use App\Models\MedicineCategory;
use App\Models\Organization;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));   // Africa/Kampala
    [, $this->organization, $this->branch] = signedInAs('pharmacist');
    $this->low = Medicine::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Filter Low', 'reorder_level' => 10]);
    stockBatch($this->low, $this->branch, 3, '2026-06-20', ['batch_number' => 'F-SOON']);
    $this->out = Medicine::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Filter Out', 'reorder_level' => 10]);
    stockBatch($this->out, $this->branch, 8, '2026-06-01', ['batch_number' => 'F-OLD']);
});

test('an unknown status or category is no filter, never an error', function (string $route, array $query) {
    $html = $this->get(route($route, $query))->assertOk()->getContent();

    expect($html)->toContain('Filter Low')->toContain('Filter Out')->not->toContain('Reset Filters');
})->with([
    'low stock: In Stock is not an alert status' => ['alerts.low-stock', ['status' => 'In Stock']],
    'low stock: junk status' => ['alerts.low-stock', ['status' => 'nonsense']],
    'low stock: array status' => ['alerts.low-stock', ['status' => ['Low Stock']]],
    'low stock: all' => ['alerts.low-stock', ['status' => 'all']],
    'low stock: missing category' => ['alerts.low-stock', ['category' => '999999']],
    'low stock: array category' => ['alerts.low-stock', ['category' => ['1']]],
    'expiry: Safe is not an alert status' => ['alerts.expiry', ['status' => 'Safe']],
    'expiry: junk status' => ['alerts.expiry', ['status' => 'expired ']],
    'expiry: array search' => ['alerts.expiry', ['search' => ['x']]],
    'expiry: non-numeric category' => ['alerts.expiry', ['category' => '1 OR 1=1']],
]);

test('another organization\'s category id is no filter', function () {
    $foreign = MedicineCategory::factory()->create(['organization_id' => Organization::factory()->create()->id, 'name' => 'Foreign Category']);

    $this->get(route('alerts.low-stock', ['category' => $foreign->id]))->assertSee('Filter Low')->assertSee('Filter Out')->assertDontSee('Foreign Category');
    $this->get(route('alerts.expiry', ['category' => $foreign->id]))->assertSee('F-SOON')->assertSee('F-OLD')->assertDontSee('Foreign Category');
});

test('the dashboard filter values open the right filtered page with the option selected', function (string $route, string $status, string $shown, string $hidden) {
    $html = $this->get(route($route, ['status' => $status]))->getContent();

    expect($html)->toContain($shown)->not->toContain($hidden)
        ->toContain('<option value="'.$status.'" selected>'.$status.'</option>');
})->with([
    'Out of Stock' => ['alerts.low-stock', 'Out of Stock', 'Filter Out', 'Filter Low'],
    'Low Stock' => ['alerts.low-stock', 'Low Stock', 'Filter Low', 'Filter Out'],
    'Expired' => ['alerts.expiry', 'Expired', 'F-OLD', 'F-SOON'],
    'Expiring Soon' => ['alerts.expiry', 'Expiring Soon', 'F-SOON', 'F-OLD'],
]);

test('page links keep the search, category and status', function () {
    $category = MedicineCategory::factory()->create(['organization_id' => $this->organization->id]);
    foreach (range(1, 5) as $number) {
        $medicine = Medicine::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Paged '.$number, 'medicine_category_id' => $category->id]);
        stockBatch($medicine, $this->branch, 1, '2026-06-0'.$number, ['batch_number' => 'PAGED-'.$number]);
    }
    $filters = ['search' => 'Paged', 'category' => $category->id, 'status' => 'Expired'];

    $this->get(route('alerts.expiry', $filters))->assertSee(e(route('alerts.expiry', [...$filters, 'page' => 2])), false);
    $this->get(route('alerts.low-stock', [...$filters, 'status' => 'Out of Stock']))->assertSee(e(route('alerts.low-stock', [...$filters, 'status' => 'Out of Stock', 'page' => 2])), false);
});

test('search text, medicine names and batch numbers are escaped', function () {
    $evil = Medicine::factory()->create(['organization_id' => $this->organization->id, 'name' => '<script>alert(1)</script>', 'reorder_level' => 10]);
    stockBatch($evil, $this->branch, 2, '2026-06-20', ['batch_number' => '<b>B1</b>']);

    $low = $this->get(route('alerts.low-stock', ['search' => '"><script>x</script>']))->getContent();
    $expiry = $this->get(route('alerts.expiry'))->getContent();

    expect($low)->not->toContain('<script>x</script>')->toContain('&quot;&gt;&lt;script&gt;x&lt;/script&gt;')
        ->and($this->get(route('alerts.low-stock'))->getContent())->not->toContain('<script>alert(1)</script>')->toContain('&lt;script&gt;alert(1)&lt;/script&gt;')
        ->and($expiry)->not->toContain('<script>alert(1)</script>')->not->toContain('<b>B1</b>')->toContain('&lt;b&gt;B1&lt;/b&gt;');
});

test('a percent sign or underscore in the search is matched literally', function () {
    $this->get(route('alerts.low-stock', ['search' => '%']))->assertDontSee('Filter Low')->assertSee('No low-stock alerts match these filters.');
    $this->get(route('alerts.expiry', ['search' => '_']))->assertDontSee('F-SOON')->assertSee('No expiry alerts match these filters.');
});
