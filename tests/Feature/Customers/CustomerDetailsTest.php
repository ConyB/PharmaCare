<?php

use App\Models\Customer;

test('the details page shows the stored information, the record context and the frozen zero figures for a customer without sales', function () {
    [, $organization] = signedInAs('admin');
    $customer = Customer::factory()->create([
        'organization_id' => $organization->id, 'name' => 'Grace Nakato', 'phone' => '+256 700 111222',
        'email' => 'grace@mail.test', 'address' => 'Plot 4', 'notes' => 'Prefers morning visits',
    ]);

    $html = $this->get(route('customers.show', $customer))->assertOk()->getContent();

    expect($html)->toContain('Customer record and permitted sales context.')
        ->and($html)->toContain('<a href="tel:+256700111222">+256 700 111222</a>')
        ->and($html)->toContain('<a href="mailto:grace@mail.test">grace@mail.test</a>')
        ->and($html)->toContain('Plot 4')
        ->and($html)->toContain('Prefers morning visits')
        ->and($html)->toContain('#'.$customer->id)
        ->and($html)->toContain($customer->created_at->format('d M Y'))
        // Since L12 the figures are real (Customers/CustomerSalesTest covers customers with sales).
        ->and($html)->toContain('<span>Completed Purchases</span><strong>0</strong>')
        ->and($html)->toContain('<span>Total Spent</span><strong>UGX 0</strong>')
        ->and($html)->toContain('<span>Last Purchase</span><strong>—</strong><small>No completed sales</small>')
        ->and($html)->toContain('No sales have been recorded for this customer yet.')
        ->and($html)->toContain('Completed sales will appear here when available.')
        ->and($html)->toContain('<span>0 records</span>');
});

test('the status badge sits beside the title', function () {
    [, $organization] = signedInAs('admin');
    $customer = Customer::factory()->inactive()->create(['organization_id' => $organization->id, 'name' => 'Paused Person']);

    $this->get(route('customers.show', $customer))
        ->assertSee('page-header-title-line', false)
        ->assertSeeInOrder(['<h1>Paused Person</h1>', 'Inactive'], false);
});

test('missing optional values show a dash', function () {
    [, $organization] = signedInAs('admin');
    $customer = Customer::factory()->create(['organization_id' => $organization->id, 'name' => 'Bare Minimum']);

    $html = $this->get(route('customers.show', $customer))->getContent();

    expect($html)->toContain('<dt>Phone</dt><dd>—</dd>')
        ->and($html)->toContain('<dt>Email</dt><dd>—</dd>')
        ->and($html)->toContain('<dt>Address</dt><dd>—</dd>')
        ->and($html)->toContain('<dt>Notes</dt><dd>—</dd>');
});

test('the administrator and the pharmacist see the notes and the prescription history', function (string $role) {
    [, $organization] = signedInAs($role);
    $customer = Customer::factory()->create(['organization_id' => $organization->id, 'notes' => 'Visible note text']);

    $this->get(route('customers.show', $customer))
        ->assertSee('<dt>Notes</dt>', false)
        ->assertSee('Visible note text')
        ->assertSee('Prescription History')
        ->assertSee('No prescription records are linked to this customer.')
        ->assertDontSee('is-odd', false);
})->with(['admin', 'pharmacist']);

test('the cashier gets no notes and no prescription history anywhere in the page', function () {
    [, $organization] = signedInAs('cashier');
    $customer = Customer::factory()->create(['organization_id' => $organization->id, 'notes' => 'Hidden note text']);

    $html = $this->get(route('customers.show', $customer))->assertOk()->getContent();

    expect($html)->not->toContain('Hidden note text')
        ->and($html)->not->toContain('<dt>Notes</dt>')
        ->and($html)->not->toContain('Prescription History')
        ->and($html)->not->toContain('No prescription records')
        ->and($html)->toContain('Sales History')
        ->and($html)->toContain('is-odd');
});

test('the cashier details page also hides notes from a customer without notes', function () {
    [, $organization] = signedInAs('cashier');
    $customer = Customer::factory()->create(['organization_id' => $organization->id]);

    $this->get(route('customers.show', $customer))->assertDontSee('Notes');
});

test('details text is escaped, in the links too', function () {
    [, $organization] = signedInAs('admin');
    $customer = Customer::factory()->create([
        'organization_id' => $organization->id, 'name' => '<b>Bold</b>', 'email' => 'a@b.c?bcc=x"><i>',
        'address' => '<script>alert(1)</script>', 'notes' => '<img src=x onerror=alert(1)>',
    ]);

    $html = $this->get(route('customers.show', $customer))->getContent();

    expect($html)->not->toContain('<b>Bold</b>')
        ->and($html)->not->toContain('<script>alert(1)</script>')
        ->and($html)->not->toContain('<img src=x')
        ->and($html)->not->toContain('<i>')
        ->and($html)->toContain('href="mailto:a@b.c%3Fbcc%3Dx%22%3E%3Ci%3E"');
});

test('the back button goes to the list', function () {
    [, $organization] = signedInAs('cashier');
    $customer = Customer::factory()->create(['organization_id' => $organization->id]);

    $this->get(route('customers.show', $customer))->assertSee('href="'.route('customers.index').'"', false)->assertSee('Back to Customers');
});
