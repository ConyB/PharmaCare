<?php

use App\Models\Branch;
use App\Models\Medicine;
use App\Models\MedicineCategory;
use App\Models\Supplier;

/*
 * A hand-made request can send an array where a field expects text. Validation refuses it and redirects back with the
 * request flashed as old input; the shared form components must then still render the page (they used to throw
 * "htmlspecialchars(): Argument #1 must be of type string, array given"). Each case posts an array in ONE field, follows
 * the redirect and expects the form page to render. Modal forms send the _modal (and, for Edit, _record) they really
 * post, so the old input is really read.
 */

beforeEach(function () {
    [$this->user, $this->organization] = signedInAs('admin');
});

test('an array in a category field does not break the categories page', function (string $form, string $field) {
    $category = MedicineCategory::factory()->create(['organization_id' => $this->organization->id]);
    $edit = $form === 'category-edit';
    $body = [...categoryPayload(), '_modal' => $form, $field => ['x']];

    $request = $this->followingRedirects()->from(route('categories.index'));
    $response = $edit ? $request->put(route('categories.update', $category), [...$body, '_record' => $category->id]) : $request->post(route('categories.store'), $body);

    $response->assertOk()->assertSee('Categories');
})->with(fn () => collect(['category-add', 'category-edit'])->crossJoin(['name', 'description', 'status'])->all());

test('an array in a supplier field does not break the suppliers page', function (string $form, string $field) {
    $supplier = Supplier::factory()->create(['organization_id' => $this->organization->id]);
    $edit = $form === 'supplier-edit';
    $body = [...supplierPayload(), '_modal' => $form, $field => ['x']];

    $request = $this->followingRedirects()->from(route('suppliers.index'));
    $response = $edit ? $request->put(route('suppliers.update', $supplier), [...$body, '_record' => $supplier->id]) : $request->post(route('suppliers.store'), $body);

    $response->assertOk()->assertSee('Suppliers');
})->with(fn () => collect(['supplier-add', 'supplier-edit'])->crossJoin(['name', 'contact_person', 'phone', 'email', 'address', 'notes', 'status'])->all());

test('an array in a branch field does not break the branches page', function (string $form, string $field) {
    Branch::factory()->main()->create(['organization_id' => $this->organization->id]);
    $branch = Branch::factory()->create(['organization_id' => $this->organization->id]);
    $edit = $form === 'branch-edit';
    $body = [...branchPayload(), '_modal' => $form, $field => ['x']];

    $request = $this->followingRedirects()->from(route('branches.index'));
    $response = $edit ? $request->put(route('branches.update', $branch), [...$body, '_record' => $branch->id]) : $request->post(route('branches.store'), $body);

    $response->assertOk()->assertSee('Branches');
})->with(fn () => collect(['branch-add', 'branch-edit'])->crossJoin(['name', 'code', 'phone', 'email', 'address'])->all());

test('an array in a medicine field, a select included, does not break the add or edit page', function (string $page, string $field) {
    $category = MedicineCategory::factory()->create(['organization_id' => $this->organization->id]);
    $medicine = Medicine::factory()->create(['organization_id' => $this->organization->id, 'medicine_category_id' => $category->id]);
    $body = [
        'name' => 'Panadol', 'generic_name' => 'Paracetamol', 'medicine_category_id' => $category->id, 'dosage_form' => 'Tablet', 'strength' => '500 mg',
        'unit' => 'Pack', 'selling_price' => '25000', 'reorder_level' => '20', 'description' => 'Pain.', 'status' => 'Active', '_page_form' => 'medicine', $field => ['x'],
    ];

    $request = $this->followingRedirects()->from($page === 'create' ? route('medicines.create') : route('medicines.edit', $medicine));
    $response = $page === 'create' ? $request->post(route('medicines.store'), $body) : $request->put(route('medicines.update', $medicine), $body);

    $response->assertOk()->assertSee('Medicine');
})->with(fn () => collect(['create', 'edit'])->crossJoin(['name', 'generic_name', 'medicine_category_id', 'dosage_form', 'strength', 'unit', 'selling_price', 'reorder_level', 'description', 'status'])->all());

test('normal old input and defaults still show: a text field, a textarea and a selected option', function () {
    MedicineCategory::factory()->create(['organization_id' => $this->organization->id]);

    // A modal that failed keeps what was typed, the textarea and the chosen option included.
    $this->from(route('categories.index'))->post(route('categories.store'), ['_modal' => 'category-add', 'name' => '', 'description' => 'Kept description', 'status' => 'Inactive']);
    $this->get(route('categories.index'))
        ->assertSee('Kept description')
        ->assertSee('<option value="Inactive" selected>', false);

    // A page form keeps a chosen option too.
    $this->from(route('medicines.create'))->post(route('medicines.store'), ['_page_form' => 'medicine', 'name' => 'Kept Name', 'dosage_form' => 'Syrup']);
    $this->get(route('medicines.create'))
        ->assertSee('value="Kept Name"', false)
        ->assertSee('<option value="Syrup" selected>', false);
});

test('a default still shows when there is no old input', function () {
    $this->get(route('medicines.create'))->assertSee('<option value="" selected>', false);
    $this->get(route('categories.index'))->assertSee('<option value="Active" selected>', false);
});
