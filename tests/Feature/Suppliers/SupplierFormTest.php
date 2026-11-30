<?php

use App\Enums\RecordStatus;
use App\Models\Organization;
use App\Models\Supplier;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    [$this->admin, $this->organization] = signedInAdministrator();
});

/** Posts an Add Supplier form from the list page. */
function addSupplier(object $test, array $overrides = [])
{
    return $test->from(route('suppliers.index'))->post(route('suppliers.store'), supplierPayload($overrides));
}

test('a valid supplier is saved for the signed-in organization and the success toast follows', function () {
    addSupplier($this)->assertRedirect(route('suppliers.index'))->assertSessionHasNoErrors()
        ->assertSessionHas('toast', ['type' => 'success', 'message' => 'Supplier added successfully.']);

    $supplier = Supplier::sole();
    expect($supplier->organization_id)->toBe($this->organization->id)
        ->and($supplier->name)->toBe('Acme Pharma Supplies')
        ->and($supplier->contact_person)->toBe('Jane Doe')
        ->and($supplier->phone)->toBe('+256 700 000000')
        ->and($supplier->email)->toBe('info@acme.test')
        ->and($supplier->address)->toBe('Plot 1, Test Road')
        ->and($supplier->notes)->toBe('Delivers on Mondays.')
        ->and($supplier->status)->toBe(RecordStatus::Active);
});

test('only a name is needed: the other fields are saved as null', function () {
    addSupplier($this, ['contact_person' => '', 'phone' => '  ', 'email' => '', 'address' => '', 'notes' => "\r\n "])->assertSessionHasNoErrors();

    $supplier = Supplier::sole();
    expect($supplier->contact_person)->toBeNull()->and($supplier->phone)->toBeNull()->and($supplier->email)->toBeNull()
        ->and($supplier->address)->toBeNull()->and($supplier->notes)->toBeNull();
});

test('typed values are cleaned: names on one line, phone and email trimmed with capitals kept, line breaks single', function () {
    addSupplier($this, [
        'name' => "  Acme \u{00A0} Pharma\t Supplies ",
        'contact_person' => '  Jane    Doe ',
        'phone' => ' +256 700   000000 ',
        'email' => "  Info@Acme.TEST\u{00A0}",
        'address' => "Line 1\r\nLine 2\r\n",
    ])->assertSessionHasNoErrors();

    $supplier = Supplier::sole();
    expect($supplier->name)->toBe('Acme Pharma Supplies')
        ->and($supplier->contact_person)->toBe('Jane Doe')
        ->and($supplier->phone)->toBe('+256 700   000000')
        ->and($supplier->email)->toBe('Info@Acme.TEST')
        ->and($supplier->address)->toBe("Line 1\nLine 2");
});

test('the status select is validated and saved on add, for both values', function (string $status) {
    addSupplier($this, ['status' => $status])->assertSessionHasNoErrors();

    expect(Supplier::sole()->status->value)->toBe($status);
})->with(['Active', 'Inactive']);

test('an invalid or missing status is refused on add and on edit', function (mixed $status) {
    $existing = Supplier::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Existing']);
    $body = supplierPayload(['status' => $status]);
    $body = $status === null ? array_diff_key($body, ['status' => 1]) : $body;

    $this->from(route('suppliers.index'))->post(route('suppliers.store'), $body)->assertSessionHasErrors(['status' => 'Choose a valid status.']);
    $this->from(route('suppliers.index'))->put(route('suppliers.update', $existing), [...$body, 'name' => 'Existing'])->assertSessionHasErrors(['status' => 'Choose a valid status.']);

    expect(Supplier::count())->toBe(1)->and($existing->fresh()->status)->toBe(RecordStatus::Active);
})->with(['bogus', 'active', '', null, [['Active']], 1]);

test('editing saves every field including the status, in both directions', function () {
    $supplier = Supplier::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Before', 'contact_person' => 'Old']);

    $this->put(route('suppliers.update', $supplier), supplierPayload(['name' => 'After', 'status' => 'Inactive']))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('toast', ['type' => 'success', 'message' => 'Supplier updated successfully.']);

    expect($supplier->fresh())->name->toBe('After')->contact_person->toBe('Jane Doe')->status->toBe(RecordStatus::Inactive);

    $this->put(route('suppliers.update', $supplier), supplierPayload(['name' => 'After', 'contact_person' => '', 'status' => 'Active']))->assertSessionHasNoErrors();

    expect($supplier->fresh())->contact_person->toBeNull()->status->toBe(RecordStatus::Active);
});

test('an injected organization_id is ignored on add and on edit', function () {
    $other = Organization::factory()->create();

    addSupplier($this, ['organization_id' => $other->id])->assertSessionHasNoErrors();
    $supplier = Supplier::sole();
    expect($supplier->organization_id)->toBe($this->organization->id);

    $this->put(route('suppliers.update', $supplier), supplierPayload(['organization_id' => $other->id]))->assertSessionHasNoErrors();
    expect($supplier->fresh()->organization_id)->toBe($this->organization->id)
        ->and(Supplier::forOrganization($other->id)->count())->toBe(0);
});

test('the name rules and messages', function () {
    addSupplier($this, ['name' => ''])->assertSessionHasErrors(['name' => 'Supplier name is required.']);
    addSupplier($this, ['name' => " \u{00A0} "])->assertSessionHasErrors(['name' => 'Supplier name is required.']);
    addSupplier($this, ['name' => str_repeat('a', 181)])->assertSessionHasErrors(['name' => 'Supplier name must not exceed 180 characters.']);
    addSupplier($this, ['name' => str_repeat('a', 180)])->assertSessionHasNoErrors();

    expect(Supplier::count())->toBe(1);
});

test('the contact person limit is 150 characters', function () {
    addSupplier($this, ['contact_person' => str_repeat('a', 151)])->assertSessionHasErrors(['contact_person' => 'Contact person must not exceed 150 characters.']);
    addSupplier($this, ['contact_person' => str_repeat('a', 150)])->assertSessionHasNoErrors();
});

test('address and notes allow 1000 characters and a line break counts as one', function (string $field, string $label) {
    addSupplier($this, [$field => str_repeat('a', 1001)])->assertSessionHasErrors([$field => $label.' must not exceed 1000 characters.']);
    addSupplier($this, ['name' => 'Exactly', $field => str_repeat('a', 500)."\r\n".str_repeat('a', 499)])->assertSessionHasNoErrors();
    addSupplier($this, ['name' => 'One too many', $field => str_repeat('a', 500)."\r\n".str_repeat('a', 500)])->assertSessionHasErrors($field);

    expect(Supplier::where('name', 'Exactly')->sole()->{$field})->toHaveLength(1000);
})->with([['address', 'Address'], ['notes', 'Notes']]);

test('phone numbers follow the frozen pattern: 6 to 30 characters, digits, spaces and hyphens, a leading plus', function (string $phone, bool $valid) {
    $response = addSupplier($this, ['phone' => $phone]);

    $valid ? $response->assertSessionHasNoErrors() : $response->assertSessionHasErrors(['phone' => 'Enter a valid business phone number.']);
})->with([
    'international' => ['+256 700 000000', true],
    'plain digits' => ['0700123456', true],
    'hyphens' => ['070-012-3456', true],
    'shortest (6)' => ['123456', true],
    'exactly 30' => ['+'.'7777777777777777777777777777'.'7', true],
    'over 30' => ['+'.'7777777777777777777777777777'.'77', false],
    'a non-breaking space inside' => ["+256\u{00A0}700 000000", true],
    'five characters' => ['12345', false],
    'letters' => ['abcdefg', false],
    'a trailing letter' => ['0700123456x', false],
    'brackets' => ['(0700) 123456', false],
    'a leading hyphen' => ['-700123456', false],
    'a plus in the middle' => ['0700+123456', false],
    'Arabic-Indic digits' => ["\u{0661}\u{0662}\u{0663}\u{0664}\u{0665}\u{0666}\u{0667}", false],
    'full-width digits' => ["\u{FF11}\u{FF12}\u{FF13}\u{FF14}\u{FF15}\u{FF16}\u{FF17}", false],
    'Arabic-Indic digits after a plus' => ["+\u{0661}\u{0662}\u{0663}\u{0664}\u{0665}\u{0666}\u{0667}", false],
]);

test('email addresses follow the frozen pattern, with capitals kept', function (string $email, bool $valid) {
    $response = addSupplier($this, ['email' => $email]);

    $valid ? $response->assertSessionHasNoErrors() : $response->assertSessionHasErrors(['email' => 'Enter a valid email address.']);
    if ($valid) {
        expect(Supplier::sole()->email)->toBe($email);
    }
})->with([
    'simple' => ['a@b.c', true],
    'capitals kept' => ['Info@Acme.TEST', true],
    'a plus tag' => ['a+tag@mail.example.test', true],
    'several dots' => ['first.last@mail.example.test', true],
    'consecutive dots (the prototype accepts them)' => ['a..b@c.d', true],
    'accented letters (the prototype accepts them)' => ['é@x.com', true],
    'a question mark (the prototype accepts it)' => ['a@b.c?x=1', true],
    'no dot in the domain' => ['a@b', false],
    'no local part' => ['@b.c', false],
    'a space' => ['a b@c.d', false],
    'two at signs' => ['a@@b.c', false],
    'an at sign after the domain' => ['a@b.c@d', false],
    'a dot at the end' => ['a@b.', false],
    'nothing before the last dot' => ['a@.c', false],
    'a non-breaking space inside' => ["a\u{00A0}b@c.d", false],
]);

test('an email or phone over its limit shows the format message', function () {
    addSupplier($this, ['email' => str_repeat('a', 146).'@b.co'])->assertSessionHasErrors(['email' => 'Enter a valid email address.']);
    addSupplier($this, ['email' => str_repeat('a', 145).'@b.co'])->assertSessionHasNoErrors();
});

test('arrays and other non-text values never cause an error', function (string $field) {
    $response = $this->from(route('suppliers.index'))->post(route('suppliers.store'), [...supplierPayload(), $field => ['x', ['y']]]);

    $response->assertRedirect(route('suppliers.index'))->assertSessionHasErrors($field);
    expect(Supplier::count())->toBe(0);
})->with(['name', 'contact_person', 'phone', 'email', 'address', 'notes', 'status']);

test('invalid UTF-8 and control characters are refused or saved without an error', function () {
    $this->from(route('suppliers.index'))->post(route('suppliers.store'), supplierPayload(['name' => "Bad \xC3\x28 name", 'phone' => "\xFF\xFE12345", 'email' => "a\xC3\x28@b.c"]))
        ->assertRedirect(route('suppliers.index'));

    expect(Supplier::count())->toBeLessThanOrEqual(1);
});

test('a failed save keeps the toast out: it is flashed only after the supplier is saved', function () {
    addSupplier($this, ['name' => ''])->assertSessionMissing('toast');

    expect(Supplier::count())->toBe(0);
});

test('there is no delete, create, show or edit route for suppliers', function () {
    $supplier = Supplier::factory()->create(['organization_id' => $this->organization->id]);

    $uris = collect(Route::getRoutes()->getRoutes())->filter(fn ($route) => str_starts_with($route->uri(), 'suppliers'));

    expect($uris->contains(fn ($route) => in_array('DELETE', $route->methods(), true)))->toBeFalse()
        ->and($uris->map->uri()->sort()->values()->all())->toBe(['suppliers', 'suppliers', 'suppliers/{supplier}', 'suppliers/{supplier}/activate', 'suppliers/{supplier}/deactivate']);

    $this->delete('/suppliers/'.$supplier->id)->assertStatus(405);
    $this->get('/suppliers/'.$supplier->id)->assertStatus(405);
    $this->get('/suppliers/create')->assertNotFound();
    expect(Supplier::count())->toBe(1);
});

test('a pharmacist and a cashier get 403 on every write route, whether or not the supplier exists, and nothing changes', function (string $role) {
    $user = userWithRole($role, $this->organization, $this->admin->branch);
    $mine = Supplier::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Mine']);
    $foreign = Supplier::factory()->create(['name' => 'Foreign']);
    $this->actingAs($user);

    $this->post(route('suppliers.store'), supplierPayload())->assertForbidden();

    foreach ([$mine->id, $foreign->id, 999999] as $id) {
        $this->put('/suppliers/'.$id, supplierPayload())->assertForbidden();
        $this->patch('/suppliers/'.$id.'/deactivate')->assertForbidden();
        $this->patch('/suppliers/'.$id.'/activate')->assertForbidden();
    }

    expect(Supplier::count())->toBe(2)->and($mine->fresh()->name)->toBe('Mine')->and($mine->fresh()->status)->toBe(RecordStatus::Active);
})->with(['pharmacist', 'cashier']);

test('another organizations supplier is a 404 on every write route for the administrator', function () {
    $foreign = Supplier::factory()->create(['name' => 'Foreign']);

    $this->put(route('suppliers.update', $foreign), supplierPayload())->assertNotFound();
    $this->patch(route('suppliers.deactivate', $foreign))->assertNotFound();
    $this->patch(route('suppliers.activate', $foreign))->assertNotFound();

    expect($foreign->fresh()->name)->toBe('Foreign')->and($foreign->fresh()->status)->toBe(RecordStatus::Active);
});

test('guests are redirected from every write route', function () {
    auth()->logout();
    $supplier = Supplier::factory()->create();

    $this->post(route('suppliers.store'), supplierPayload())->assertRedirect(route('login'));
    $this->put(route('suppliers.update', $supplier), supplierPayload())->assertRedirect(route('login'));
    $this->patch(route('suppliers.deactivate', $supplier))->assertRedirect(route('login'));
});

test('a non-numeric id never reaches the controller', function () {
    $this->put('/suppliers/abc', supplierPayload())->assertNotFound();
    $this->patch('/suppliers/abc/activate')->assertNotFound();
});
