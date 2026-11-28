<?php

use App\Models\MedicineCategory;

beforeEach(function () {
    [$this->admin, $this->organization] = signedInAdministrator();
    $this->category = MedicineCategory::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Existing']);
});

/** Submits a failing Add or Edit form and returns the page it redirects back to. */
function failedCategorySubmit(object $test, string $modal, ?MedicineCategory $record, array $overrides = []): string
{
    $body = ['_modal' => $modal, ...categoryPayload(['name' => '']), ...$overrides];

    if ($record) {
        $body['_record'] = $record->id;
        $test->from(route('categories.index'))->put(route('categories.update', $record), $body)->assertRedirect(route('categories.index'));
    } else {
        $test->from(route('categories.index'))->post(route('categories.store'), $body)->assertRedirect(route('categories.index'));
    }

    return $test->get(route('categories.index'))->assertOk()->getContent();
}

test('a page with no failed form reopens nothing', function () {
    expect($this->get(route('categories.index'))->getContent())->not->toContain('data-reopen')->not->toContain('is-invalid');
});

test('a failed add reopens the add modal with its error and old input', function () {
    $html = failedCategorySubmit($this, 'category-add', null, ['description' => 'typed text', 'status' => 'Inactive']);

    expect($html)->toMatch('/id="category-add"[^>]*data-reopen/')
        ->and($html)->not->toMatch('/id="category-edit"[^>]*data-reopen/')
        ->and($html)->toContain('Category name is required.')
        ->and($html)->toContain('typed text')
        ->and($html)->toMatch('/id="category-add-status".*?<option value="Inactive" selected>/s');
    expect(MedicineCategory::count())->toBe(1);
});

test('a failed edit reopens the edit modal for that record and keeps its errors', function () {
    $html = failedCategorySubmit($this, 'category-edit', $this->category, ['name' => 'x', 'description' => str_repeat('d', 501)]);

    expect($html)->toMatch('/id="category-edit"[^>]*data-reopen/')
        ->and($html)->toContain('data-failed-record="'.$this->category->id.'"')
        ->and($html)->toContain(route('categories.update', $this->category))
        ->and($html)->toContain('Description must not exceed 500 characters.');
});

test('a duplicate name shows under the name field and the one error toast follows', function () {
    MedicineCategory::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Taken']);

    $html = failedCategorySubmit($this, 'category-add', null, ['name' => 'taken']);

    expect($html)->toContain('A category with this name already exists.')->toContain('Please correct the highlighted fields.');
});

test('the add modal never carries the failed edit record', function () {
    $html = failedCategorySubmit($this, 'category-edit', $this->category, ['name' => '']);

    expect($html)->not->toMatch('/id="category-add"[^>]*data-reopen/');
});
