<?php

use App\Models\Medicine;
use App\Models\MedicineCategory;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    [$this->admin, $this->organization] = signedInAdministrator();
});

function categoryWithMedicines(object $test, string $name, int $count, array $medicine = []): MedicineCategory
{
    $category = MedicineCategory::factory()->create(['organization_id' => $test->organization->id, 'name' => $name]);
    for ($number = 1; $number <= $count; $number++) {
        Medicine::factory()->create(['organization_id' => $test->organization->id, 'medicine_category_id' => $category->id, 'name' => sprintf('%s med %02d', $name, $number), ...$medicine]);
    }

    return $category;
}

/** The details JSON of every category row, keyed by category name. */
function categoryDetailsByName(string $html): array
{
    preg_match_all('/data-category-details="([^"]*)"/', $html, $matches);
    $details = [];
    foreach ($matches[1] as $json) {
        $row = json_decode(html_entity_decode($json), true);
        $details[$row['name']] = $row;
    }

    return $details;
}

test('the medicines column and the Medicine Count count every medicine of the category whatever its status', function () {
    $category = categoryWithMedicines($this, 'Counted', 3);
    Medicine::factory()->inactive()->create(['organization_id' => $this->organization->id, 'medicine_category_id' => $category->id]);
    categoryWithMedicines($this, 'Other', 2);

    $html = $this->get(route('categories.index'))->assertOk()->getContent();

    expect(categoryDetailsByName($html)['Counted']['medicine_count'])->toBe(4)
        ->and(categoryDetailsByName($html)['Other']['medicine_count'])->toBe(2)
        ->and(preg_match_all('/<span class="medicine-count">(\d+)<\/span>/', $html, $counts))->toBe(2)
        ->and($counts[1])->toBe(['4', '2']);
});

test('the preview lists the first four medicine names by name, then the number that are not listed', function () {
    categoryWithMedicines($this, 'Big', 7);

    $big = categoryDetailsByName($this->get(route('categories.index'))->getContent())['Big'];

    expect($big['medicines'])->toBe(['Big med 01', 'Big med 02', 'Big med 03', 'Big med 04'])
        ->and($big['more'])->toBe(3)
        ->and($big['medicine_count'])->toBe(7);
});

test('a category with four or fewer medicines has no more, and an empty one has none to list', function () {
    categoryWithMedicines($this, 'Exactly Four', 4);
    categoryWithMedicines($this, 'Empty', 0);

    $details = categoryDetailsByName($this->get(route('categories.index'))->getContent());

    expect($details['Exactly Four']['more'])->toBe(0)->and($details['Exactly Four']['medicines'])->toHaveCount(4)
        ->and($details['Empty']['medicines'])->toBe([])->and($details['Empty']['medicine_count'])->toBe(0);
});

test('the Details modal has the preview, its empty text and the View Medicines link', function () {
    $this->get(route('categories.index'))
        ->assertSee('Medicines in this category')
        ->assertSee('No medicines are currently assigned to this category.')
        ->assertSee('View Medicines')
        ->assertSee('href="'.route('medicines.index').'"', false);
});

test('medicine names are only ever placed in the page as escaped JSON, never as markup', function () {
    categoryWithMedicines($this, 'Safe', 1, ['name' => '<img src=x onerror=alert(1)>']);

    $html = $this->get(route('categories.index'))->getContent();

    expect($html)->not->toContain('<img src=x')->and(categoryDetailsByName($html)['Safe']['medicines'])->toBe(['<img src=x onerror=alert(1)>']);
});

test('a pharmacist sees the counts and the preview too', function () {
    categoryWithMedicines($this, 'Shared', 2);
    $this->actingAs(userWithRole('pharmacist', $this->organization, $this->admin->branch));

    expect(categoryDetailsByName($this->get(route('categories.index'))->getContent())['Shared']['medicine_count'])->toBe(2);
});

test('the page runs the same number of queries for two categories with many medicines as for five', function () {
    categoryWithMedicines($this, 'First', 6);
    categoryWithMedicines($this, 'Second', 6);
    $this->get(route('categories.index')); // the first request also loads the signed-in user's relations

    DB::enableQueryLog();
    $this->get(route('categories.index'));
    $two = count(DB::getQueryLog());

    foreach (['Third', 'Fourth', 'Fifth'] as $name) {
        categoryWithMedicines($this, $name, 6);
    }
    DB::flushQueryLog();
    $html = $this->get(route('categories.index'))->getContent();

    expect(count(DB::getQueryLog()))->toBe($two)
        ->and(categoryDetailsByName($html))->toHaveCount(5);
});

test('another organizations medicines never appear in a count or a preview', function () {
    $category = categoryWithMedicines($this, 'Mine', 1);
    // A medicine of another organization can not normally point at this category; the count and the preview still filter by organization.
    DB::table('medicines')->insert([
        'organization_id' => Medicine::factory()->create()->organization_id, 'medicine_category_id' => $category->id, 'name' => 'Intruder', 'dosage_form' => 'Tablet', 'strength' => '1 mg',
        'unit' => 'Tablet', 'selling_price' => 1, 'reorder_level' => 1, 'status' => 'Active', 'created_at' => now(), 'updated_at' => now(),
    ]);

    $mine = categoryDetailsByName($this->get(route('categories.index'))->getContent())['Mine'];

    expect($mine['medicines'])->toBe(['Mine med 01'])->and($mine['medicine_count'])->toBe(1);
});
