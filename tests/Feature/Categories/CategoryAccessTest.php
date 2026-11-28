<?php

use App\Models\MedicineCategory;

/** @return list<array{string, string}> every category route as [method, url] for an existing category */
function categoryRoutesFor(MedicineCategory $category): array
{
    return [
        ['get', route('categories.index')],
        ['post', route('categories.store')],
        ['put', route('categories.update', $category)],
        ['patch', route('categories.activate', $category)],
        ['patch', route('categories.deactivate', $category)],
    ];
}

test('guests are sent to the sign-in page on every category route', function () {
    $category = MedicineCategory::factory()->create();

    foreach (categoryRoutesFor($category) as [$method, $url]) {
        $this->{$method}($url)->assertRedirect(route('login'));
    }
});

test('a cashier gets 403 on every category route, whether or not the record exists', function () {
    [$organization, $main] = organizationWithMainBranch();
    $category = MedicineCategory::factory()->create(['organization_id' => $organization->id]);
    $this->actingAs(userWithRole('cashier', $organization, $main));

    foreach (categoryRoutesFor($category) as [$method, $url]) {
        $this->{$method}($url, categoryPayload())->assertForbidden();
    }

    $this->put('/categories/999999', categoryPayload())->assertForbidden();
    $this->patch('/categories/999999/deactivate')->assertForbidden();
});

test('a pharmacist may open the list but nothing that writes', function () {
    [$organization, $main] = organizationWithMainBranch();
    $category = MedicineCategory::factory()->create(['organization_id' => $organization->id, 'name' => 'Pain Relief']);
    $this->actingAs(userWithRole('pharmacist', $organization, $main));

    $this->get(route('categories.index'))->assertOk()->assertSee('Pain Relief');

    foreach (categoryRoutesFor($category) as [$method, $url]) {
        if ($method !== 'get') {
            $this->{$method}($url, categoryPayload())->assertForbidden();
        }
    }
    $this->put('/categories/999999', categoryPayload())->assertForbidden();
    expect($category->fresh()->name)->toBe('Pain Relief')->and(MedicineCategory::count())->toBe(1);
});

test('the administrator can open the list', function () {
    signedInAdministrator();

    $this->get(route('categories.index'))->assertOk()->assertSee('Categories | ', false)->assertSee('Medicine Categories');
});

test("another organization's category is a 404 on update, activate and deactivate", function () {
    signedInAdministrator();
    $foreign = MedicineCategory::factory()->create(['name' => 'Foreign']);

    $this->put(route('categories.update', $foreign), categoryPayload())->assertNotFound();
    $this->patch(route('categories.activate', $foreign))->assertNotFound();
    $this->patch(route('categories.deactivate', $foreign))->assertNotFound();
    expect($foreign->fresh()->name)->toBe('Foreign')->and($foreign->fresh()->status->value)->toBe('Active');
});

test("the list never shows another organization's categories or counts them", function () {
    [, $organization] = signedInAdministrator();
    MedicineCategory::factory()->create(['organization_id' => $organization->id, 'name' => 'Mine']);
    MedicineCategory::factory()->count(3)->create(['name' => 'Theirs']);

    $this->get(route('categories.index'))->assertSee('Mine')->assertDontSee('Theirs')->assertSee('Showing 1–1 of 1 records');
});

test('there is no delete route and no details or edit page', function () {
    signedInAdministrator();
    $category = MedicineCategory::factory()->create();

    $this->delete(route('categories.update', $category))->assertStatus(405);
    $this->get(route('categories.update', $category))->assertStatus(405);
    $this->get('/categories/'.$category->id.'/edit')->assertNotFound();
    expect(MedicineCategory::count())->toBe(1);
});

test('the sidebar links to categories for the administrator and the pharmacist but not the cashier', function (string $role, bool $sees) {
    [$organization, $main] = organizationWithMainBranch();
    $this->actingAs(userWithRole($role, $organization, $main));

    $page = $this->get(route('dashboard'))->assertOk();
    $sees ? $page->assertSee(route('categories.index')) : $page->assertDontSee(route('categories.index'));
})->with([['admin', true], ['pharmacist', true], ['cashier', false]]);

test('the categories sidebar item is the active one on the page', function () {
    signedInAdministrator();

    $this->get(route('categories.index'))
        ->assertSee('href="'.route('categories.index').'"', false)
        ->assertSee('nav-link-item active', false);
});
