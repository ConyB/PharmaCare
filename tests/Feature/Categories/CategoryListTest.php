<?php

use App\Enums\RecordStatus;
use App\Models\MedicineCategory;

beforeEach(function () {
    [$this->admin, $this->organization, $this->main] = signedInAdministrator();
});

function makeCategory(object $test, array $attributes = []): MedicineCategory
{
    return MedicineCategory::factory()->create(['organization_id' => $test->organization->id, ...$attributes]);
}

/** @return list<string> the category names in the order the page shows them */
function listedCategoryNames(string $html): array
{
    preg_match_all('/<span class="category-name">(.*?)<\/span>/', $html, $matches);

    return array_map('html_entity_decode', $matches[1]);
}

test('categories are listed by name, five to a page', function () {
    foreach (['Zinc', 'Antacids', 'Mild Pain', 'Balms', 'Yeast', 'Cough'] as $name) {
        makeCategory($this, ['name' => $name]);
    }

    $first = $this->get(route('categories.index'))->assertSee('Showing 1–5 of 6 records')->getContent();
    expect(listedCategoryNames($first))->toBe(['Antacids', 'Balms', 'Cough', 'Mild Pain', 'Yeast']);

    expect(listedCategoryNames($this->get(route('categories.index', ['page' => 2]))->assertSee('Showing 6–6 of 6 records')->getContent()))->toBe(['Zinc']);
});

test('search finds a category by name or description, ignoring case', function (string $field) {
    makeCategory($this, ['name' => 'Needle', 'description' => 'plain', $field => 'Findable Text']);
    makeCategory($this, ['name' => 'Hay', 'description' => 'straw']);

    $names = listedCategoryNames($this->get(route('categories.index', ['search' => 'findable']))->getContent());

    expect($names)->toBe([$field === 'name' ? 'Findable Text' : 'Needle']);
})->with(['name', 'description']);

test('a search with percent or underscore signs finds them literally', function () {
    makeCategory($this, ['name' => '50% Off']);
    makeCategory($this, ['name' => 'Other']);

    expect(listedCategoryNames($this->get(route('categories.index', ['search' => '%']))->getContent()))->toBe(['50% Off']);
});

test('the status filter works and pagination keeps the filters', function () {
    foreach (range(1, 7) as $number) {
        makeCategory($this, ['name' => 'Active '.$number]);
    }
    makeCategory($this, ['name' => 'Retired', 'status' => RecordStatus::Inactive]);

    expect(listedCategoryNames($this->get(route('categories.index', ['status' => 'Inactive']))->getContent()))->toBe(['Retired']);

    $page = $this->get(route('categories.index', ['status' => 'Active', 'search' => 'Active']))->getContent();
    expect($page)->toContain('status=Active')->toContain('search=Active')->toContain('page=2');
});

test('the summary counts the whole organization, whatever the filters are', function () {
    makeCategory($this, ['name' => 'One']);
    makeCategory($this, ['name' => 'Two']);
    makeCategory($this, ['name' => 'Three', 'status' => RecordStatus::Inactive]);
    MedicineCategory::factory()->count(4)->create(); // another organization

    $html = $this->get(route('categories.index', ['search' => 'One']))->getContent();

    expect($html)->toMatch('/Total Categories<\/span><strong class="stat-value">3</')
        ->and($html)->toMatch('/Active Categories<\/span><strong class="stat-value">2</')
        ->and($html)->toMatch('/Inactive Categories<\/span><strong class="stat-value">1</');
});

test('there are three different empty states', function () {
    $this->get(route('categories.index'))->assertSee('No medicine categories yet.')->assertSee('Add Category');

    makeCategory($this, ['name' => 'Only']);

    $this->get(route('categories.index', ['search' => 'zzz']))->assertSee('No categories match your search.')->assertSee('Try another category name or description.');
    $this->get(route('categories.index', ['status' => 'Inactive']))->assertSee('No categories match the selected filters.')->assertSee('Reset filters to restore the category list.');
});

test('the medicines column shows the number of medicines, zero for an empty category', function () {
    makeCategory($this, ['name' => 'Only']);

    $this->get(route('categories.index'))->assertSee('<span class="medicine-count">0</span>', false);
});

test('the pharmacist sees the list and details but no add, edit or status buttons', function () {
    makeCategory($this, ['name' => 'Visible']);
    $this->actingAs(userWithRole('pharmacist', $this->organization, $this->main));

    $html = $this->get(route('categories.index'))->assertOk()->getContent();

    expect($html)->toContain('Visible')->toContain('data-category-details')
        ->and($html)->not->toContain('Add Category')->not->toContain('data-modal-open')->not->toContain('data-confirm-form')
        ->and($html)->not->toContain('Import CSV');
});

test('the pharmacist with no categories sees the empty state without an add button', function () {
    $this->actingAs(userWithRole('pharmacist', $this->organization, $this->main));

    $this->get(route('categories.index'))->assertSee('No medicine categories yet.')->assertDontSee('Add Category');
});

test('a page past the end goes to the last page and keeps the toast', function () {
    foreach (range(1, 6) as $number) {
        makeCategory($this, ['name' => 'Cat '.$number]);
    }

    $this->withSession(['toast' => ['type' => 'success', 'message' => 'Category added successfully.']])
        ->get(route('categories.index', ['page' => 9]))
        ->assertRedirect(route('categories.index', ['page' => 2]))
        ->assertSessionHas('toast');
});

test('row text is escaped', function () {
    makeCategory($this, ['name' => '<script>alert(1)</script>', 'description' => '<b>bold</b>']);

    $this->get(route('categories.index'))->assertDontSee('<script>alert(1)</script>', false)->assertDontSee('<b>bold</b>', false);
});
