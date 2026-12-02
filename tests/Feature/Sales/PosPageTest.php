<?php

use App\Models\Branch;
use App\Models\Customer;
use App\Models\MedicineCategory;
use App\Models\Organization;
use App\Support\ActiveBranch;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));   // Africa/Kampala
});

test('guests are sent to sign in, for the page and for the checkout', function () {
    $this->get(route('pos.index'))->assertRedirect(route('login'));
    $this->post(route('pos.checkout'), [])->assertRedirect(route('login'));
});

test('every role opens the Point of Sale in the frozen layout', function (string $role) {
    signedInAs($role);

    $this->get(route('pos.index'))
        ->assertSee('<title>Point of Sale | PharmaCare Pharmacy</title>', false)
        ->assertSeeInOrder(['Sales', 'Point of Sale', 'Create and complete pharmacy sales.'])
        ->assertSee('placeholder="Search medicines..."', false)
        ->assertSee('<option value="all">All Categories</option>', false)
        ->assertSee('<h2>Current Sale</h2>', false)
        ->assertSee('<option value="">Walk-in Customer</option>', false)
        ->assertSee('Your cart is empty.<br>Search for medicines and add them to begin a sale.', false)
        ->assertSee('Payment Method *')
        ->assertSee('<option value="Cash">Cash</option>', false)
        ->assertSee('Mobile Money')
        ->assertSee('Complete Sale')
        ->assertSee('Clear Cart')
        ->assertSee('id="posError"', false)
        ->assertSee('assets/js/pos.js', false)
        ->assertDontSee('Discount');
})->with(['admin', 'pharmacist', 'cashier']);

test('an inactive user is signed out instead of seeing the Point of Sale', function () {
    [$organization, $branch] = organizationWithMainBranch();
    $this->actingAs(userWithRole('cashier', $organization, $branch, ['status' => 'Inactive']));

    $this->get(route('pos.index'))->assertRedirect(route('login'));

    $this->assertGuest();
});

test('the catalog lists the organization\'s Active medicines with the active branch\'s saleable units, by name', function () {
    [, $organization, $branch] = signedInAs('cashier');
    $stocked = saleMedicine($organization, '2500.50', ['name' => 'Bravo Tabs', 'generic_name' => 'Bravogen', 'strength' => '250mg', 'dosage_form' => 'Tablet']);
    stockBatch($stocked, $branch, 7, '2026-06-15');                                                    // expires today: counted
    stockBatch($stocked, $branch, 40, '2026-06-14');                                                   // expired: not counted
    stockBatch($stocked, Branch::factory()->create(['organization_id' => $organization->id]), 900, '2027-01-01');   // another branch
    $empty = saleMedicine($organization, '100.00', ['name' => 'Alpha Syrup']);
    saleMedicine($organization, '100.00', ['name' => 'Retired Med', 'status' => 'Inactive']);
    saleMedicine(Organization::factory()->create(), '100.00', ['name' => 'Foreign Med']);

    $html = $this->get(route('pos.index'))->getContent();

    expect($html)->toContain('data-medicine-id="'.$stocked->id.'"')
        ->toContain('data-price-cents="250050"')
        ->toContain('data-saleable="7"')
        ->toContain('<strong>Bravo Tabs</strong>')
        ->toContain('<span>Bravogen &middot; 250mg Tablet</span>')
        ->toContain('<b>UGX 2,500.50</b>')
        ->toContain('<small>7 saleable units</small>')
        ->toContain('data-search="bravo tabs bravogen 250mg"')
        ->toMatch('/data-medicine-id="'.$empty->id.'"[^>]*data-saleable="0"[^>]*disabled/s')
        ->not->toContain('Retired Med')
        ->not->toContain('Foreign Med')
        ->and(strpos($html, 'Alpha Syrup'))->toBeLessThan(strpos($html, 'Bravo Tabs'))
        ->and($html)->toContain('id="posNoMatch" hidden');
});

test('with no Active medicine the frozen no-match text shows', function () {
    signedInAs('pharmacist');

    $this->get(route('pos.index'))->assertSee('<p class="text-secondary" id="posNoMatch">No saleable medicines match this search.</p>', false);
});

test('an Administrator sees the stock of the branch they switched to', function () {
    [$admin, $organization, $main] = signedInAs('admin');
    $other = Branch::factory()->create(['organization_id' => $organization->id]);
    $medicine = saleMedicine($organization);
    stockBatch($medicine, $main, 3, '2027-01-01');
    stockBatch($medicine, $other, 11, '2027-01-01');

    $html = $this->withSession([ActiveBranch::SESSION_KEY => $other->id])->get(route('pos.index'))->getContent();

    expect($html)->toContain('data-saleable="11"')->toContain('name="form_branch_id" value="'.$other->id.'"');
});

test('only Active categories and Active customers of the organization are offered', function () {
    [, $organization] = signedInAs('cashier');
    MedicineCategory::factory()->create(['organization_id' => $organization->id, 'name' => 'Antibiotics']);
    MedicineCategory::factory()->create(['organization_id' => $organization->id, 'name' => 'Old Category', 'status' => 'Inactive']);
    $active = Customer::factory()->create(['organization_id' => $organization->id, 'name' => 'Grace Active']);
    Customer::factory()->inactive()->create(['organization_id' => $organization->id, 'name' => 'Paused Person']);
    Customer::factory()->create(['name' => 'Foreign Customer']);

    $this->get(route('pos.index'))
        ->assertSee('>Antibiotics</option>', false)
        ->assertSee('<option value="'.$active->id.'" >Grace Active</option>', false)
        ->assertDontSee('Old Category')
        ->assertDontSee('Paused Person')
        ->assertDontSee('Foreign Customer');
});

test('the form carries a one-time token and the branch it was rendered for, and form_complete is its last field', function () {
    [, , $branch] = signedInAs('cashier');

    $html = $this->get(route('pos.index'))->getContent();

    expect($html)->toMatch('/name="form_token" value="[A-Za-z0-9]{40}"/')
        ->toContain('name="form_branch_id" value="'.$branch->id.'"')
        ->toMatch('/<input type="hidden" name="form_complete" value="1">\s*<\/form>/')
        ->and(substr_count($html, 'name="items'))->toBe(0);
});

test('a new token is issued on every load, so two pages are two separate sales', function () {
    signedInAs('cashier');

    preg_match('/name="form_token" value="([A-Za-z0-9]{40})"/', $this->get(route('pos.index'))->getContent(), $first);
    preg_match('/name="form_token" value="([A-Za-z0-9]{40})"/', $this->get(route('pos.index'))->getContent(), $second);

    expect($first[1])->not->toBe($second[1]);
});

test('after a refused checkout the cart, customer, payment and amount are refilled and the message is in #posError', function () {
    [, $organization, $branch] = signedInAs('cashier');
    $medicine = saleMedicine($organization, '1000.00');
    stockBatch($medicine, $branch, 9, '2027-01-01');
    $customer = Customer::factory()->create(['organization_id' => $organization->id]);

    $this->followingRedirects()
        ->post(route('pos.checkout'), salePayload($branch, [[$medicine, 3]], ['customer_id' => (string) $customer->id, 'amount_paid' => '2500']))
        ->assertSee('<div class="invalid-feedback d-block" id="posError" role="alert" tabindex="-1">Cash received must cover the total.</div>', false)
        ->assertSee('<script type="application/json" id="posOldCart">[['.$medicine->id.',3]]</script>', false)
        ->assertSee('<option value="'.$customer->id.'" selected>', false)
        ->assertSee('name="amount_paid" class="form-control" type="number" min="0" step="any" inputmode="decimal" value="2500"', false);
});

test('the refilled cart keeps only catalog medicines and whole quantities', function () {
    [, $organization] = signedInAs('cashier');
    $medicine = saleMedicine($organization);
    $foreign = saleMedicine(Organization::factory()->create());

    $this->withSession(['_old_input' => ['items' => [
        ['medicine_id' => (string) $medicine->id, 'quantity' => '2'],
        ['medicine_id' => (string) $medicine->id, 'quantity' => '5'],
        ['medicine_id' => (string) $foreign->id, 'quantity' => '1'],
        ['medicine_id' => ['x'], 'quantity' => '1'],
        ['medicine_id' => '999999', 'quantity' => '1e3'],
        'junk',
    ]]])->get(route('pos.index'))
        ->assertSee('<script type="application/json" id="posOldCart">[['.$medicine->id.',2]]</script>', false);
});

test('medicine and customer text is escaped in the tiles, their data attributes and the select', function () {
    [, $organization] = signedInAs('cashier');
    saleMedicine($organization, '100.00', ['name' => '<script>alert(1)</script>', 'generic_name' => '"><img src=x onerror=alert(2)>']);
    Customer::factory()->create(['organization_id' => $organization->id, 'name' => '<b>Bold</b>']);

    $html = $this->get(route('pos.index'))->getContent();

    expect($html)->not->toContain('<script>alert(1)</script>')
        ->not->toContain('<img src=x')
        ->not->toContain('<b>Bold</b>')
        ->toContain('data-name="&lt;script&gt;alert(1)&lt;/script&gt;"');
});
