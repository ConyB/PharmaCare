<?php

use App\Models\Branch;
use App\Models\Medicine;
use App\Models\MedicineCategory;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));   // Africa/Kampala
});

test('names typed by users are printed as text in every report, in both scopes', function (string $route) {
    [, $organization, $main] = signedInAs('admin');
    $branch = Branch::factory()->create(['organization_id' => $organization->id, 'name' => "<i>Kira</i> O'Hara"]);
    $category = MedicineCategory::factory()->create(['organization_id' => $organization->id, 'name' => '<b>Cat</b> & "Co"']);
    $medicine = Medicine::factory()->create(['organization_id' => $organization->id, 'medicine_category_id' => $category->id,
        'name' => "<script>alert(1)</script> D'Arcy", 'strength' => '<u>5 mg</u>', 'reorder_level' => 10]);
    stockBatch($medicine, $main, 2, '2026-06-20', ['batch_number' => '<em>B-1</em>']);
    stockBatch($medicine, $branch, 2, '2026-06-01', ['batch_number' => '<em>B-2</em>']);

    foreach ([[], ['scope' => 'all'], ['scope' => 'all', 'search' => "D'Arcy"]] as $query) {
        $html = $this->get(route($route, $query))->assertOk()->getContent();

        expect($html)->not->toContain('<script>alert(1)</script>')->not->toContain('<b>Cat</b>')->not->toContain('<u>5 mg</u>')
            ->not->toContain('<em>B-')->not->toContain('<i>Kira</i>')
            ->toContain(e("<script>alert(1)</script> D'Arcy"));
    }

    expect($this->get(route($route, ['scope' => 'all']))->getContent())->toContain(e("<i>Kira</i> O'Hara"));
})->with(['reports.inventory', 'reports.low-stock', 'reports.expiry']);
