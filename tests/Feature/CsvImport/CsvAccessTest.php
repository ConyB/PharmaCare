<?php

use App\Models\MedicineCategory;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
});

test('guests are sent to the sign-in page on every import route', function () {
    $this->get(route('imports.template', 'categories'))->assertRedirect(route('login'));
    $this->post(route('imports.upload', 'categories'))->assertRedirect(route('login'));
    $this->post(route('imports.confirm', 'categories'))->assertRedirect(route('login'));
});

test('a pharmacist and a cashier get 403 on every import route: import follows the Add permission', function (string $role) {
    [$organization, $main] = organizationWithMainBranch();
    $this->actingAs(userWithRole($role, $organization, $main));

    $this->get(route('imports.template', 'categories'))->assertForbidden();
    $this->post(route('imports.upload', 'categories'), ['file' => csvUpload("name\nA\n")])->assertForbidden();
    $this->post(route('imports.confirm', 'categories'), ['token' => 'x'])->assertForbidden();

    expect(Storage::disk('local')->allFiles())->toBe([])->and(MedicineCategory::count())->toBe(0);
})->with(['pharmacist', 'cashier']);

test('a module that is not registered is a 404', function () {
    signedInAdministrator();

    foreach (['medicines', 'users', 'branches', 'stock'] as $slug) {
        $this->get('/imports/'.$slug.'/template')->assertNotFound();
        $this->post('/imports/'.$slug, ['file' => csvUpload("name\nA\n")])->assertNotFound();
    }
});

test('the template is the headers only, as categories-import-template.csv', function () {
    signedInAdministrator();

    $response = $this->get(route('imports.template', 'categories'))->assertOk();

    expect($response->getContent())->toBe("name,description,status\r\n")
        ->and($response->headers->get('Content-Disposition'))->toBe('attachment; filename="categories-import-template.csv"')
        ->and($response->headers->get('Content-Type'))->toContain('text/csv');
});

test('the import buttons and modal are on the categories page for the administrator only', function () {
    [, $organization, $main] = signedInAdministrator();

    $this->get(route('categories.index'))
        ->assertSee('Import CSV')
        ->assertSee('Download Template')
        ->assertSee(route('imports.template', 'categories'), false)
        ->assertSee('id="csv-import"', false);

    $this->actingAs(userWithRole('pharmacist', $organization, $main));
    $this->get(route('categories.index'))->assertDontSee('Import CSV')->assertDontSee('csv-import');
});

test('uploads and confirms are rate limited per user', function () {
    signedInAdministrator();

    foreach (range(1, 20) as $attempt) {
        $this->post(route('imports.upload', 'categories'), ['file' => csvUpload('')])->assertRedirect();
    }

    $this->post(route('imports.upload', 'categories'), ['file' => csvUpload('')])->assertStatus(429);
});

test('a request that is too large for PHP shows a clear page, not a bare error', function () {
    Route::get('/_too-large', fn () => abort(413));

    $this->get('/_too-large')->assertStatus(413)->assertSee('The file is too large. CSV files must be 2 MB or smaller.');
});
