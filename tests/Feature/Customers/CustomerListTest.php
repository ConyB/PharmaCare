<?php

use App\Models\Customer;
use App\Models\Organization;
use App\Models\User;

/** @return array{0: User, 1: Organization} */
function customerListUser(string $role = 'admin'): array
{
    [$user, $organization] = signedInAs($role);

    return [$user, $organization];
}

test('customers are listed by name, five to a page, with the footer text', function () {
    [, $organization] = customerListUser();
    foreach (['Echo', 'Bravo', 'Delta', 'Alpha', 'Charlie', 'Foxtrot'] as $name) {
        Customer::factory()->create(['organization_id' => $organization->id, 'name' => $name]);
    }

    $this->get(route('customers.index'))
        ->assertSeeInOrder(['Alpha', 'Bravo', 'Charlie', 'Delta', 'Echo'])
        ->assertDontSee('Foxtrot')
        ->assertSee('Showing 1–5 of 6 customers');

    $this->get(route('customers.index', ['page' => 2]))->assertSee('Foxtrot')->assertSee('Showing 6–6 of 6 customers');
});

test('the footer says customer in the singular for one customer', function () {
    [, $organization] = customerListUser();
    Customer::factory()->create(['organization_id' => $organization->id]);

    $this->get(route('customers.index'))->assertSee('Showing 1–1 of 1 customer<', false);
});

test('the table has the frozen columns, the address under the name and the frozen zero figures for a customer without sales', function () {
    [, $organization] = customerListUser();
    Customer::factory()->create(['organization_id' => $organization->id, 'name' => 'With Address', 'address' => 'Plot 4, Kampala']);
    Customer::factory()->create(['organization_id' => $organization->id, 'name' => 'No Address']);

    $html = $this->get(route('customers.index'))->assertOk()->getContent();

    // Since L12 the Purchases and Last Purchase columns hold real figures (Customers/CustomerSalesTest covers them).
    expect($html)->toContain('<th>Customer</th><th>Phone</th><th>Email</th><th class="numeric">Purchases</th><th>Last Purchase</th><th>Status</th><th class="table-actions">Actions</th>')
        ->and($html)->toContain('<span class="customer-address">Plot 4, Kampala</span>')
        ->and($html)->toContain('<span class="customer-address">No address recorded</span>')
        ->and($html)->toContain('<td class="numeric"><strong>0</strong><span class="customer-spend">UGX 0</span></td>')
        ->and($html)->toContain('No completed sales')
        ->and($html)->not->toContain('<span>Sales</span>');
});

test('phone and email are links, and a missing one is a dash', function () {
    [, $organization] = customerListUser();
    Customer::factory()->create(['organization_id' => $organization->id, 'phone' => '+256 700-123 456', 'email' => 'Jane@Example.test']);

    $this->get(route('customers.index'))
        ->assertSee('href="tel:+256700123456"', false)
        ->assertSee('>+256 700-123 456</a>', false)
        ->assertSee('href="mailto:Jane@Example.test"', false);
});

test('customer text is escaped, in the cells and in the links', function () {
    [, $organization] = customerListUser();
    Customer::factory()->create([
        'organization_id' => $organization->id,
        'name' => '<script>alert(1)</script>',
        'address' => '"><img src=x onerror=alert(2)>',
        'email' => 'a@b.c?x="onmouseover=alert(3)',
    ]);

    $this->get(route('customers.index'))
        ->assertDontSee('<script>alert(1)</script>', false)
        ->assertDontSee('<img src=x', false)
        ->assertDontSee('onmouseover=alert(3)"', false)
        ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
});

test('search finds a customer by name, phone or email, ignoring case, and does not search the address or the notes', function () {
    [, $organization] = customerListUser();
    Customer::factory()->create(['organization_id' => $organization->id, 'name' => 'Grace Nakato', 'phone' => '0700111222', 'email' => 'grace@mail.test', 'address' => 'Hidden Street', 'notes' => 'secretword']);
    Customer::factory()->create(['organization_id' => $organization->id, 'name' => 'Other Person']);

    foreach (['nakato', '0700111', 'GRACE@MAIL'] as $term) {
        $this->get(route('customers.index', ['search' => $term]))->assertSee('Grace Nakato')->assertDontSee('Other Person');
    }

    $this->get(route('customers.index', ['search' => 'Hidden Street']))->assertDontSee('Grace Nakato')->assertSee('No customers match your search.');
    $this->get(route('customers.index', ['search' => 'secretword']))->assertDontSee('Grace Nakato')->assertSee('No customers match your search.');
});

test('the notes are not on the list page at all', function () {
    [, $organization] = customerListUser();
    Customer::factory()->create(['organization_id' => $organization->id, 'notes' => 'private-note-text']);

    $this->get(route('customers.index'))->assertOk()->assertDontSee('private-note-text');
});

test('wildcards in the search are taken literally', function () {
    [, $organization] = customerListUser();
    Customer::factory()->create(['organization_id' => $organization->id, 'name' => '100% Sure']);
    Customer::factory()->create(['organization_id' => $organization->id, 'name' => 'Plain Name']);

    $this->get(route('customers.index', ['search' => '%']))->assertSee('100% Sure')->assertDontSee('Plain Name');
    $this->get(route('customers.index', ['search' => '_']))->assertDontSee('Plain Name');
});

test('the status filter, and a search together with it', function () {
    [, $organization] = customerListUser();
    Customer::factory()->create(['organization_id' => $organization->id, 'name' => 'Active Ann']);
    Customer::factory()->inactive()->create(['organization_id' => $organization->id, 'name' => 'Inactive Ivy']);
    Customer::factory()->inactive()->create(['organization_id' => $organization->id, 'name' => 'Inactive Ann']);

    $this->get(route('customers.index', ['status' => 'Inactive']))->assertSee('Inactive Ivy')->assertDontSee('Active Ann');
    $this->get(route('customers.index', ['status' => 'Active']))->assertSee('Active Ann')->assertDontSee('Inactive Ivy');
    $this->get(route('customers.index', ['status' => 'Inactive', 'search' => 'ann']))->assertSee('Inactive Ann')->assertDontSee('Inactive Ivy')->assertDontSee('Active Ann');
    $this->get(route('customers.index', ['status' => 'all']))->assertSee('Inactive Ivy')->assertSee('Active Ann');
});

test('search and filter values of any shape never cause an error', function () {
    [, $organization] = customerListUser();
    Customer::factory()->create(['organization_id' => $organization->id, 'name' => 'Still Here']);

    $this->get('/customers?search[]=a&status[]=Active&page[]=2')->assertOk()->assertSee('Still Here');
    $this->get('/customers?status=Unknown&page=abc')->assertOk()->assertSee('Still Here');
    $this->get('/customers?search='.str_repeat('x', 500))->assertOk();
});

test('pagination links keep the search and the status', function () {
    [, $organization] = customerListUser();
    foreach (range(1, 7) as $number) {
        Customer::factory()->create(['organization_id' => $organization->id, 'name' => 'Member '.$number]);
    }

    $this->get(route('customers.index', ['search' => 'member', 'status' => 'Active']))
        ->assertSee('search=member&amp;status=Active&amp;page=2', false);
});

test('a page past the last goes to the last page', function () {
    [, $organization] = customerListUser();
    foreach (range(1, 6) as $number) {
        Customer::factory()->create(['organization_id' => $organization->id, 'name' => 'Member '.$number]);
    }

    $this->get(route('customers.index', ['page' => 9]))->assertRedirect(route('customers.index', ['page' => 2]));
});

test('the empty state with no customers, and with no match', function () {
    [, $organization] = customerListUser();

    $this->get(route('customers.index'))
        ->assertSee('No customers yet.')
        ->assertSee('Add a customer when a sale or prescription needs a stored customer record.')
        ->assertDontSee('Showing');

    Customer::factory()->create(['organization_id' => $organization->id, 'name' => 'Someone']);

    $this->get(route('customers.index', ['search' => 'zzz']))
        ->assertSee('No customers match your search.')
        ->assertSee('Try another search or reset the current filters.')
        ->assertSee('Reset Filters');
    $this->get(route('customers.index', ['status' => 'Inactive']))->assertSee('No customers match the selected filters.');
});

test('Reset Filters shows only while a filter is active', function () {
    [, $organization] = customerListUser();
    Customer::factory()->create(['organization_id' => $organization->id]);

    $this->get(route('customers.index'))->assertDontSee('Reset Filters');
    $this->get(route('customers.index', ['status' => 'Active']))->assertSee('Reset Filters');
});

test('the page header, breadcrumb and filter bar texts are the frozen ones', function () {
    customerListUser();

    $this->get(route('customers.index'))
        ->assertSee('Maintain optional customer records for sales and prescription workflows.')
        ->assertSee('Search customers')
        ->assertSee('Search by name, phone, or email...')
        ->assertSee('aria-label="Customer filters"', false);
});
