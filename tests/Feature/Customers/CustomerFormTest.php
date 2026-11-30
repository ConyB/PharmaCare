<?php

use App\Enums\RecordStatus;
use App\Models\Customer;
use App\Models\Organization;

beforeEach(function () {
    [$this->user, $this->organization] = signedInAs('admin');
});

function addCustomer(object $test, array $overrides = [], array $extra = [])
{
    return $test->from(route('customers.create'))->post(route('customers.store'), [...customerPayload($overrides), ...$extra]);
}

function editCustomer(object $test, Customer $customer, array $overrides = [], array $extra = [])
{
    return $test->from(route('customers.edit', $customer))->put(route('customers.update', $customer), [...customerPayload($overrides), ...$extra]);
}

test('adding a customer saves it for the signed-in organization, opens its details and flashes the success toast', function () {
    $response = addCustomer($this);

    $customer = Customer::sole();
    $response->assertRedirect(route('customers.show', $customer))
        ->assertSessionHas('toast', ['type' => 'success', 'message' => 'Customer added successfully.']);

    expect($customer->organization_id)->toBe($this->organization->id)
        ->and($customer->status)->toBe(RecordStatus::Active)
        ->and($customer->name)->toBe('Grace Nakato')
        ->and($customer->phone)->toBe('+256 700 111222')
        ->and($customer->email)->toBe('grace@mail.test')
        ->and($customer->address)->toBe('Plot 4, Test Road')
        ->and($customer->notes)->toBe('Prefers morning visits.');
});

test('the add page has the frozen texts, fields, limits and help text', function () {
    $html = $this->get(route('customers.create'))->assertOk()->getContent();

    expect($html)->toContain('<title>Customers | ')
        ->and($html)->toContain('<h1>Add Customer</h1>')
        ->and($html)->toContain('Create an optional customer record for sales and prescription workflows.')
        ->and($html)->toContain('Back to Customers')
        ->and($html)->toContain('name="_page_form"')
        ->and($html)->toContain('maxlength="150"')
        ->and($html)->toContain('Optional contact number, up to 30 characters.')
        ->and($html)->toContain('autocomplete="name"')
        ->and($html)->toContain('autocomplete="tel"')
        ->and($html)->toContain('autocomplete="email"')
        ->and($html)->toContain('autocomplete="street-address"')
        ->and($html)->toContain('data-once')
        ->and($html)->not->toContain('name="status"')
        ->and($html)->toContain('<i data-lucide="user-plus" aria-hidden="true"></i>Add Customer</button>');
});

test('the edit page shows the saved values, the frozen texts and goes back to the customer', function () {
    $customer = Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Edit Me', 'phone' => '0700123456', 'email' => 'e@m.test', 'address' => 'Somewhere', 'notes' => 'A note']);

    $html = $this->get(route('customers.edit', $customer))->assertOk()->getContent();

    expect($html)->toContain('<h1>Edit Customer</h1>')
        ->and($html)->toContain('Update the selected customer’s stored contact information.')
        ->and($html)->toContain('Back to Customer<')
        ->and($html)->toContain('value="Edit Me"')
        ->and($html)->toContain('value="0700123456"')
        ->and($html)->toContain('A note')
        ->and($html)->toContain('name="_method" value="PUT"')
        ->and($html)->toContain('Save Changes')
        ->and($html)->not->toContain('name="status"')
        ->and($html)->toContain('href="'.route('customers.show', $customer).'">Cancel</a>');
});

test('an add form posted from the form page returns to it with errors, old input and the shared error toast', function () {
    addCustomer($this, ['name' => '', 'phone' => 'abc', 'address' => 'Typed address'])
        ->assertRedirect(route('customers.create'));

    // (assertSessionHasErrors would clear the flashed errors before the page is opened, so the page itself is the proof.)

    $this->get(route('customers.create'))
        ->assertSee('Customer name is required.')
        ->assertSee('Enter a valid phone number with at least 7 digits.')
        ->assertSee('Typed address')
        ->assertSee('value="abc"', false)
        ->assertSee('Please correct the highlighted fields.');

    expect(Customer::count())->toBe(0);
});

test('a failed edit returns to the edit page with errors and old input and changes nothing', function () {
    $customer = Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Before']);

    editCustomer($this, $customer, ['name' => ''])->assertRedirect(route('customers.edit', $customer));

    $this->get(route('customers.edit', $customer))->assertSee('Customer name is required.')->assertSee('Please correct the highlighted fields.');
    expect($customer->fresh()->name)->toBe('Before');
});

test('editing saves the changes, opens the details and flashes the success toast', function () {
    $customer = Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Before']);

    editCustomer($this, $customer, ['name' => 'After', 'phone' => '', 'email' => '', 'address' => '', 'notes' => ''])
        ->assertRedirect(route('customers.show', $customer))
        ->assertSessionHas('toast', ['type' => 'success', 'message' => 'Customer updated successfully.']);

    $fresh = $customer->fresh();
    expect($fresh->name)->toBe('After')->and($fresh->phone)->toBeNull()->and($fresh->email)->toBeNull()->and($fresh->address)->toBeNull()->and($fresh->notes)->toBeNull();
});

test('the success toast is flashed only after the customer is saved', function () {
    addCustomer($this, ['name' => ''])->assertSessionMissing('toast');
});

test('a name is trimmed, its whitespace collapsed (non-breaking spaces and tabs included) and empty optional fields become null', function () {
    addCustomer($this, ['name' => "  Grace \u{00A0} \t Nakato \n", 'phone' => '  0700123456  ', 'email' => '  ', 'address' => " \n ", 'notes' => '']);

    $customer = Customer::sole();
    expect($customer->name)->toBe('Grace Nakato')->and($customer->phone)->toBe('0700123456')
        ->and($customer->email)->toBeNull()->and($customer->address)->toBeNull()->and($customer->notes)->toBeNull();
});

test('only the name is required', function () {
    addCustomer($this, ['phone' => null, 'email' => null, 'address' => null, 'notes' => null])->assertSessionHasNoErrors();

    expect(Customer::sole()->phone)->toBeNull();
});

test('the name limit is 150 characters after cleaning', function () {
    addCustomer($this, ['name' => str_repeat('a', 150)])->assertSessionHasNoErrors();
    addCustomer($this, ['name' => str_repeat('a', 151)])->assertSessionHasErrors(['name' => 'Customer name must not exceed 150 characters.']);
    addCustomer($this, ['name' => '   '])->assertSessionHasErrors(['name' => 'Customer name is required.']);

    expect(Customer::count())->toBe(1);
});

test('address and notes are limited to 1000 characters and a typed line break counts as one', function () {
    $lines = implode("\r\n", array_fill(0, 500, 'a'));   // 500 + 499 breaks = 999 characters once each break is one

    addCustomer($this, ['address' => $lines, 'notes' => str_repeat('n', 1000)])->assertSessionHasNoErrors();
    expect(Customer::sole()->address)->toBe(implode("\n", array_fill(0, 500, 'a')));

    addCustomer($this, ['address' => str_repeat('a', 1001)])->assertSessionHasErrors(['address' => 'Address must not exceed 1000 characters.']);
    addCustomer($this, ['notes' => str_repeat('n', 1001)])->assertSessionHasErrors(['notes' => 'Notes must not exceed 1000 characters.']);
});

test('a phone accepts only digits, plus, parentheses, hyphens and whitespace with at least 7 digits, and 30 characters at most', function (string $phone, ?string $error) {
    $response = addCustomer($this, ['phone' => $phone]);

    $error === null ? $response->assertSessionHasNoErrors() : $response->assertSessionHasErrors(['phone' => $error]);
})->with([
    'plain' => ['0700123456', null],
    'international' => ['+256 700 123456', null],
    'parentheses and hyphens' => ['(0700) 123-456', null],
    'exactly seven digits' => ['1234567', null],
    'six digits' => ['123456', 'Enter a valid phone number with at least 7 digits.'],
    'letters' => ['0700 CALL ME', 'Enter a valid phone number with at least 7 digits.'],
    'a full stop' => ['0700.123.456', 'Enter a valid phone number with at least 7 digits.'],
    'Arabic-Indic digits' => ['٠٧٠٠١٢٣٤٥٦٧', 'Enter a valid phone number with at least 7 digits.'],
    'full-width digits' => ['０７００１２３４５６７', 'Enter a valid phone number with at least 7 digits.'],
    'only symbols' => ['+()- ()-', 'Enter a valid phone number with at least 7 digits.'],
    'exactly 30 characters' => [str_repeat('1', 30), null],
    '31 characters' => [str_repeat('1', 31), 'Phone must not exceed 30 characters.'],
    '31 characters but a letter (format first)' => [str_repeat('1', 30).'x', 'Enter a valid phone number with at least 7 digits.'],
    'an inner tab' => ["0700\t123456", null],
    'an inner non-breaking space' => ["0700\u{00A0}123456", null],
]);

test('an email follows the frozen pattern and is kept as typed, capitals included', function (string $email, ?string $error) {
    $response = addCustomer($this, ['email' => $email]);

    $error === null ? $response->assertSessionHasNoErrors() : $response->assertSessionHasErrors(['email' => $error]);
})->with([
    'plain' => ['jane@example.test', null],
    'capitals' => ['Jane.Doe@Example.TEST', null],
    'a query tail' => ['a@b.c?x=1', null],
    'consecutive dots' => ['a..b@c.d', null],
    'exactly 150 characters' => ['a@'.str_repeat('b', 146).'.c', null],
    '151 characters' => ['a@'.str_repeat('b', 147).'.c', 'Enter a valid email address of up to 150 characters.'],
    'no domain dot' => ['a@b', 'Enter a valid email address of up to 150 characters.'],
    'no local part' => ['@b.c', 'Enter a valid email address of up to 150 characters.'],
    'two at signs' => ['a@@b.c', 'Enter a valid email address of up to 150 characters.'],
    'an inner space' => ['a b@c.d', 'Enter a valid email address of up to 150 characters.'],
    'a trailing dot' => ['a@b.', 'Enter a valid email address of up to 150 characters.'],
]);

test('an email keeps its capitals when saved', function () {
    addCustomer($this, ['email' => 'Jane.Doe@Example.TEST']);

    expect(Customer::sole()->email)->toBe('Jane.Doe@Example.TEST');
});

test('two customers with the same name, phone and email are both saved', function () {
    addCustomer($this)->assertSessionHasNoErrors();
    addCustomer($this)->assertSessionHasNoErrors();

    expect(Customer::count())->toBe(2);
});

test('an editing user may keep the same name as another customer', function () {
    Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Grace Nakato']);
    $other = Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Someone Else']);

    editCustomer($this, $other, ['name' => 'Grace Nakato'])->assertSessionHasNoErrors();

    expect(Customer::where('name', 'Grace Nakato')->count())->toBe(2);
});

test('an injected organization_id, status and id are ignored on add', function () {
    $foreign = Organization::factory()->create();

    addCustomer($this, [], ['organization_id' => $foreign->id, 'status' => 'Inactive', 'id' => 999999, 'created_at' => '2001-01-01']);

    $customer = Customer::sole();
    expect($customer->organization_id)->toBe($this->organization->id)
        ->and($customer->status)->toBe(RecordStatus::Active)
        ->and($customer->id)->not->toBe(999999)
        ->and($customer->created_at->year)->not->toBe(2001);
});

test('an injected organization_id and status are ignored on edit, and an edit never changes the status', function () {
    $foreign = Organization::factory()->create();
    $customer = Customer::factory()->inactive()->create(['organization_id' => $this->organization->id]);

    editCustomer($this, $customer, ['name' => 'Renamed'], ['organization_id' => $foreign->id, 'status' => 'Active']);

    $fresh = $customer->fresh();
    expect($fresh->name)->toBe('Renamed')->and($fresh->organization_id)->toBe($this->organization->id)->and($fresh->status)->toBe(RecordStatus::Inactive);
});

test('an edit does not undo a deactivation made while the edit form was open', function () {
    $customer = Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Open Form']);

    $this->get(route('customers.edit', $customer))->assertOk();
    $this->patch(route('customers.deactivate', $customer))->assertRedirect();   // someone else deactivates it
    editCustomer($this, $customer, ['name' => 'Saved Late'])->assertSessionHasNoErrors();

    $fresh = $customer->fresh();
    expect($fresh->name)->toBe('Saved Late')->and($fresh->status)->toBe(RecordStatus::Inactive);
});

test('another organizations customer cannot be edited and is a 404', function () {
    $foreign = Customer::factory()->create(['name' => 'Foreign']);

    $this->get(route('customers.edit', $foreign))->assertNotFound();
    $this->put(route('customers.update', $foreign), customerPayload(['name' => 'Hacked']))->assertNotFound();

    expect($foreign->fresh()->name)->toBe('Foreign');
});

test('text that is not text, arrays included, is refused with a message and the form pages still render', function (string $field) {
    addCustomer($this, [], [$field => ['x', 'y']])->assertRedirect(route('customers.create'))->assertSessionHasErrors($field);

    $this->followingRedirects()->from(route('customers.create'))->post(route('customers.store'), customerPayload([$field => ['x', 'y']]))->assertOk();
    expect(Customer::count())->toBe(0);
})->with(['name', 'phone', 'email', 'address', 'notes']);

test('an array sent to an edit also redisplays the edit page without an error', function () {
    $customer = Customer::factory()->create(['organization_id' => $this->organization->id]);

    $this->followingRedirects()->from(route('customers.edit', $customer))
        ->put(route('customers.update', $customer), customerPayload(['name' => ['x'], 'address' => [['deep']]]))
        ->assertOk()->assertSee('Customer name is required.');
});

test('text with bytes that are not UTF-8 is cleaned and saved without a server error', function () {
    addCustomer($this, ['name' => "Bad\xC3\x28Name", 'address' => "Bad\xFFAddress"])->assertSessionHasNoErrors();

    expect(Customer::sole()->name)->toStartWith('Bad')->and(mb_check_encoding(Customer::sole()->address, 'UTF-8'))->toBeTrue();
});

test('a bare character or unusual text is stored as typed and escaped when shown', function () {
    addCustomer($this, ['name' => '<b>O\'Neil</b> & "Sons"']);

    $customer = Customer::sole();
    expect($customer->name)->toBe('<b>O\'Neil</b> & "Sons"');
    $this->get(route('customers.show', $customer))->assertDontSee('<b>O\'Neil</b>', false)->assertSee('&lt;b&gt;O&#039;Neil&lt;/b&gt;', false);
});

test('U+FEFF on the form: removed at the ends before our code runs; inside a value each field behaves as listed (plan D14)', function () {
    // JavaScript treats U+FEFF as whitespace (trim() and \s). OBSERVED here: the form's leading and trailing U+FEFF is
    // removed by Laravel's TrimStrings middleware, so it matches JavaScript at the ends. App\Support\Text::trim() does NOT
    // remove it, which matters for the CSV (see the CSV test). Inside a value: the name keeps it (JavaScript would turn
    // it into a space), the phone accepts it as whitespace (as JavaScript's \s does) and the email refuses it.
    $bom = "\u{FEFF}";

    addCustomer($this, ['name' => $bom.'Ann'.$bom, 'phone' => $bom.'0700123456'.$bom, 'email' => $bom.'a@b.co'.$bom, 'address' => $bom.'Street'.$bom, 'notes' => $bom.'Note'.$bom])->assertSessionHasNoErrors();

    $customer = Customer::sole();
    expect($customer->name)->toBe('Ann')->and($customer->phone)->toBe('0700123456')->and($customer->email)->toBe('a@b.co')
        ->and($customer->address)->toBe('Street')->and($customer->notes)->toBe('Note');

    addCustomer($this, ['email' => 'a'.$bom.'@b.co'])->assertSessionHasErrors(['email' => 'Enter a valid email address of up to 150 characters.']);

    addCustomer($this, ['name' => 'An'.$bom.'n', 'phone' => '0700'.$bom.'123456', 'email' => '', 'address' => 'St'.$bom.'reet', 'notes' => 'No'.$bom.'te'])->assertSessionHasNoErrors();

    $inner = Customer::orderByDesc('id')->first();
    expect($inner->name)->toBe('An'.$bom.'n')->and($inner->phone)->toBe('0700'.$bom.'123456')->and($inner->address)->toBe('St'.$bom.'reet')
        // The tel: link removes it, as it removes every JavaScript whitespace.
        ->and($inner->telHref())->toBe('tel:0700123456');
});

test('the add and edit pages need a signed-in user', function () {
    auth()->logout();
    $customer = Customer::factory()->create();

    $this->get(route('customers.create'))->assertRedirect(route('login'));
    $this->post(route('customers.store'), customerPayload())->assertRedirect(route('login'));
    $this->get(route('customers.edit', $customer))->assertRedirect(route('login'));
    $this->put(route('customers.update', $customer), customerPayload())->assertRedirect(route('login'));
    expect(Customer::count())->toBe(1);
});
