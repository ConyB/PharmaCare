<?php

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Medicine;
use App\Models\MedicineCategory;
use App\Models\Organization;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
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

/** The names a person can type that a period report prints, in the signed-in user's organization, and one more branch. */
function typedPeriodNames(Organization $organization): array
{
    return [
        'branch' => Branch::factory()->create(['organization_id' => $organization->id, 'name' => "<i>Kira</i> O'Hara"]),
        'customer' => Customer::factory()->create(['organization_id' => $organization->id, 'name' => "<script>alert(1)</script> D'Arcy"]),
        'user' => User::factory()->pharmacist()->create(['organization_id' => $organization->id, 'name' => "<b>Seller</b> O'Neil"]),
    ];
}

test('the Sales Report prints the customer, seller and branch names as text, in both scopes and when searched', function () {
    [, $organization, $main] = signedInAs('admin');
    $names = typedPeriodNames($organization);
    foreach ([$main, $names['branch']] as $branch) {
        Sale::factory()->create(['organization_id' => $organization->id, 'branch_id' => $branch->id, 'user_id' => $names['user']->id, 'customer_id' => $names['customer']->id, 'sale_date' => '2026-06-15 09:00:00']);
    }

    foreach ([[], ['scope' => 'all'], ['scope' => 'all', 'search' => "D'Arcy"], ['scope' => 'all', 'search' => "O'Neil"]] as $query) {
        $html = $this->get(route('reports.sales', $query))->assertOk()->getContent();

        expect($html)->not->toContain('<script>alert(1)</script>')->not->toContain('<b>Seller</b>')->not->toContain('<i>Kira</i>')
            ->toContain(e("<script>alert(1)</script> D'Arcy"))->toContain(e("<b>Seller</b> O'Neil"));
    }
    expect($this->get(route('reports.sales', ['scope' => 'all']))->getContent())->toContain(e("<i>Kira</i> O'Hara"));
});

test('the Purchases Report prints the supplier, invoice number, user and branch names as text, in both scopes and when searched', function () {
    [, $organization, $main] = signedInAs('admin');
    $names = typedPeriodNames($organization);
    $supplier = Supplier::factory()->create(['organization_id' => $organization->id, 'name' => '<b>Supply</b> & "Co"']);
    foreach ([$main, $names['branch']] as $branch) {
        Purchase::factory()->create(['organization_id' => $organization->id, 'branch_id' => $branch->id, 'supplier_id' => $supplier->id,
            'created_by' => $names['user']->id, 'supplier_invoice_number' => '<em>INV-1</em>', 'purchase_date' => '2026-06-15']);
    }

    foreach ([[], ['scope' => 'all'], ['scope' => 'all', 'search' => 'Supply'], ['scope' => 'all', 'search' => 'INV-1']] as $query) {
        $html = $this->get(route('reports.purchases', $query))->assertOk()->getContent();

        expect($html)->not->toContain('<b>Supply</b>')->not->toContain('<em>INV-1</em>')->not->toContain('<b>Seller</b>')->not->toContain('<i>Kira</i>')
            ->toContain(e('<b>Supply</b> & "Co"'))->toContain(e('<em>INV-1</em>'))->toContain(e("<b>Seller</b> O'Neil"));
    }
    expect($this->get(route('reports.purchases', ['scope' => 'all']))->getContent())->toContain(e("<i>Kira</i> O'Hara"));
});

test('the Stock Movement Report prints the medicine, batch, reference, user and branch names as text, in both scopes and when searched', function () {
    [, $organization, $main] = signedInAs('admin');
    $names = typedPeriodNames($organization);
    $medicine = Medicine::factory()->create(['organization_id' => $organization->id, 'name' => '<u>Med</u> & "Co"']);
    foreach ([$main, $names['branch']] as $branch) {
        StockMovement::factory()->create(['medicine_batch_id' => stockBatch($medicine, $branch, 5, '2027-01-01', ['batch_number' => '<em>B-1</em>'])->id,
            'user_id' => $names['user']->id, 'reference_number' => '<s>REF</s>', 'occurred_at' => '2026-06-15 09:00:00']);
    }

    foreach ([[], ['scope' => 'all'], ['scope' => 'all', 'search' => 'B-1'], ['scope' => 'all', 'search' => "O'Neil"]] as $query) {
        $html = $this->get(route('reports.movements', $query))->assertOk()->getContent();

        expect($html)->not->toContain('<u>Med</u>')->not->toContain('<em>B-1</em>')->not->toContain('<s>REF</s>')->not->toContain('<b>Seller</b>')->not->toContain('<i>Kira</i>')
            ->toContain(e('<u>Med</u> & "Co"'))->toContain(e('<em>B-1</em>'))->toContain(e('<s>REF</s>'))->toContain(e("<b>Seller</b> O'Neil"));
    }
    expect($this->get(route('reports.movements', ['scope' => 'all']))->getContent())->toContain(e("<i>Kira</i> O'Hara"));
});
