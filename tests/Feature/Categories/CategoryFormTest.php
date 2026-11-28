<?php

use App\Enums\RecordStatus;
use App\Models\MedicineCategory;
use App\Models\Organization;

beforeEach(function () {
    [$this->admin, $this->organization] = signedInAdministrator();
});

function addCategory(object $test, array $overrides = [], array $extra = [])
{
    return $test->from(route('categories.index'))->post(route('categories.store'), [...categoryPayload($overrides), ...$extra]);
}

test('adding a category saves it for the signed-in organization and flashes the success toast', function () {
    addCategory($this, ['name' => 'Vitamins', 'description' => 'Daily supplements', 'status' => 'Inactive'])
        ->assertRedirect(route('categories.index'))
        ->assertSessionHas('toast', ['type' => 'success', 'message' => 'Category added successfully.']);

    $category = MedicineCategory::sole();
    expect($category->name)->toBe('Vitamins')
        ->and($category->description)->toBe('Daily supplements')
        ->and($category->status)->toBe(RecordStatus::Inactive)
        ->and($category->organization_id)->toBe($this->organization->id);
});

test('an injected organization, id or timestamp is ignored', function () {
    $other = Organization::factory()->create();

    addCategory($this, ['name' => 'Injected'], ['organization_id' => $other->id, 'id' => 999, 'created_at' => '2001-01-01'])->assertSessionHasNoErrors();

    $category = MedicineCategory::sole();
    expect($category->organization_id)->toBe($this->organization->id)->and($category->id)->not->toBe(999)->and($category->created_at->year)->not->toBe(2001);
});

test('an injected organization is ignored on update too', function () {
    $category = MedicineCategory::factory()->create(['organization_id' => $this->organization->id]);
    $other = Organization::factory()->create();

    $this->put(route('categories.update', $category), [...categoryPayload(['name' => 'Renamed']), 'organization_id' => $other->id])->assertSessionHasNoErrors();

    expect($category->fresh()->organization_id)->toBe($this->organization->id)->and($category->fresh()->name)->toBe('Renamed');
});

test('the name is trimmed and its spaces collapsed, including a non-breaking space', function () {
    addCategory($this, ['name' => "  Eye \t  Drops\u{00A0}\u{00A0}Plus  "]);

    expect(MedicineCategory::sole()->name)->toBe('Eye Drops Plus');
});

test('the name rules and their messages', function (mixed $name, string $message) {
    addCategory($this, ['name' => $name])->assertSessionHasErrors(['name' => $message]);

    expect(MedicineCategory::count())->toBe(0);
})->with([
    'empty' => ['', 'Category name is required.'],
    'only spaces' => ['    ', 'Category name is required.'],
    'a list instead of text' => [['a'], 'Category name is required.'],
    '121 characters' => [str_repeat('a', 121), 'Category name must not exceed 120 characters.'],
]);

test('a name of exactly 120 characters is accepted', function () {
    addCategory($this, ['name' => str_repeat('é', 120)])->assertSessionHasNoErrors();

    expect(MedicineCategory::count())->toBe(1);
});

test('a duplicate name is refused without regard to case or accents, inactive categories included', function (string $existing, string $typed) {
    MedicineCategory::factory()->inactive()->create(['organization_id' => $this->organization->id, 'name' => $existing]);

    addCategory($this, ['name' => $typed])->assertSessionHasErrors(['name' => 'A category with this name already exists.']);

    expect(MedicineCategory::count())->toBe(1);
})->with([
    'same case' => ['Antibiotics', 'Antibiotics'],
    'other case' => ['Antibiotics', 'ANTIBIOTICS'],
    'an accent' => ['Café', 'Cafe'],
    'extra spaces' => ['Eye Drops', '  Eye   Drops '],
]);

test('the same name may exist in another organization', function () {
    MedicineCategory::factory()->create(['name' => 'Antibiotics']);

    addCategory($this)->assertSessionHasNoErrors();

    expect(MedicineCategory::count())->toBe(2);
});

test('the description rules', function () {
    addCategory($this, ['name' => 'A', 'description' => str_repeat('d', 501)])
        ->assertSessionHasErrors(['description' => 'Description must not exceed 500 characters.']);
    addCategory($this, ['name' => 'B', 'description' => str_repeat('d', 500)])->assertSessionHasNoErrors();
    addCategory($this, ['name' => 'C', 'description' => '   '])->assertSessionHasNoErrors();

    expect(MedicineCategory::where('name', 'B')->sole()->description)->toHaveLength(500)
        ->and(MedicineCategory::where('name', 'C')->sole()->description)->toBeNull();
});

test('a line break in the description counts as one character and is stored as one', function () {
    // The browser sends a typed line break as CRLF. 499 letters + one break must be exactly 500.
    addCategory($this, ['name' => 'Lines', 'description' => str_repeat('d', 250)."\r\n".str_repeat('d', 249)])->assertSessionHasNoErrors();

    $description = MedicineCategory::sole()->description;
    expect(mb_strlen($description))->toBe(500)->and($description)->toContain("\n")->not->toContain("\r");

    addCategory($this, ['name' => 'Too long', 'description' => str_repeat('d', 250)."\r\n".str_repeat('d', 250)])
        ->assertSessionHasErrors(['description']);
});

test('the status must be Active or Inactive', function (mixed $status) {
    addCategory($this, ['status' => $status])->assertSessionHasErrors(['status' => 'Choose a valid status.']);
})->with(['other text' => ['Pending'], 'lower case' => ['active'], 'empty' => ['']]);

test('editing a category saves the new values, including the status', function () {
    $category = MedicineCategory::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Old', 'description' => 'old text']);

    $this->from(route('categories.index'))->put(route('categories.update', $category), categoryPayload(['name' => 'New', 'description' => '', 'status' => 'Inactive']))
        ->assertRedirect(route('categories.index'))
        ->assertSessionHas('toast', ['type' => 'success', 'message' => 'Category updated successfully.']);

    $fresh = $category->fresh();
    expect($fresh->name)->toBe('New')->and($fresh->description)->toBeNull()->and($fresh->status)->toBe(RecordStatus::Inactive);
});

test('a category may keep its own name on edit but not take another one', function () {
    $mine = MedicineCategory::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Mine']);
    MedicineCategory::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Taken']);

    $this->put(route('categories.update', $mine), categoryPayload(['name' => 'MINE']))->assertSessionHasNoErrors();
    $this->put(route('categories.update', $mine), categoryPayload(['name' => 'taken']))->assertSessionHasErrors(['name' => 'A category with this name already exists.']);

    expect($mine->fresh()->name)->toBe('MINE');
});

test('a failed validation flashes no success toast and saves nothing', function () {
    addCategory($this, ['name' => ''])->assertSessionMissing('toast');

    expect(MedicineCategory::count())->toBe(0);
});

test('two requests adding the same name at once end in the duplicate message, not an error', function () {
    // Validation passes, then another request's row arrives just before ours is inserted.
    $organizationId = $this->organization->id;
    MedicineCategory::creating(function () use ($organizationId): void {
        static $once = true;
        if ($once) {
            $once = false;
            DB::table('medicine_categories')->insert(['organization_id' => $organizationId, 'name' => 'Racing', 'status' => 'Active', 'created_at' => now(), 'updated_at' => now()]);
        }
    });

    addCategory($this, ['name' => 'Racing'])
        ->assertRedirect(route('categories.index'))
        ->assertSessionHasErrors(['name' => 'A category with this name already exists.'])
        ->assertSessionMissing('toast');

    expect(MedicineCategory::count())->toBe(1);
});

test('the same race on edit ends in the duplicate message too', function () {
    $mine = MedicineCategory::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Mine']);
    $organizationId = $this->organization->id;
    MedicineCategory::updating(function () use ($organizationId): void {
        DB::table('medicine_categories')->insert(['organization_id' => $organizationId, 'name' => 'Racing', 'status' => 'Active', 'created_at' => now(), 'updated_at' => now()]);
    });

    $this->put(route('categories.update', $mine), categoryPayload(['name' => 'Racing']))->assertSessionHasErrors(['name' => 'A category with this name already exists.']);

    expect($mine->fresh()->name)->toBe('Mine');
});
