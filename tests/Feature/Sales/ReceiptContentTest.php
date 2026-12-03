<?php

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Organization;
use App\Models\Receipt;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\SaleCheckoutService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));   // Africa/Kampala
});

/** A real checkout (L12) by $user in $branch: 25 Paracetamol across two batches and 3 Amoxicillin; its receipt. */
function receiptCheckout(User $user, Organization $organization, Branch $branch, ?Customer $customer = null, array $names = []): Receipt
{
    $paracetamol = saleMedicine($organization, '1500.50', ['name' => $names[0] ?? 'Paracetamol']);
    $amoxicillin = saleMedicine($organization, '200.00', ['name' => $names[1] ?? 'Amoxicillin']);
    stockBatch($paracetamol, $branch, 20, '2026-12-31');
    stockBatch($paracetamol, $branch, 50, '2027-05-31');
    stockBatch($amoxicillin, $branch, 10, '2027-01-31');

    $sale = app(SaleCheckoutService::class)->checkout($user, $branch, salePayload($branch, [[$paracetamol, 25], [$amoxicillin, 3]], [
        'customer_id' => $customer ? (string) $customer->id : '', 'amount_paid' => '40000',
    ]));

    return $sale->receipt()->sole();
}

/** The receipt card alone (the shell around it lists branch and user names too). */
function receiptCard(string $html): string
{
    preg_match('/<article class="app-card receipt">.*?<\/article>/s', $html, $card);

    return $card[0] ?? '';
}

test('the receipt shows its stored number, time, branch, sale, items and money, and the default name without settings', function () {
    [$cashier, $organization, $branch] = signedInAs('cashier');
    $branch->forceFill(['address' => 'Plot 5 Kampala Road', 'phone' => '0700 111222'])->save();
    $customer = Customer::factory()->create(['organization_id' => $organization->id, 'name' => 'Grace Nakato']);
    $receipt = receiptCheckout($cashier, $organization, $branch, $customer);

    $card = receiptCard($this->get(route('receipts.show', $receipt))->assertOk()->getContent());

    expect($card)->toContain('<h1>PharmaCare Pharmacy</h1>')
        ->toContain('<p><strong>Main Branch</strong><br>Plot 5 Kampala Road &middot; 0700 111222</p>')
        ->toContain('<p>Receipt RCP-2026-000001</p>')
        ->toContain('<p>15 Jun 2026 10:00 AM &middot; SAL-2026-000001</p>')
        ->toContain('<span>Customer</span><strong>Grace Nakato</strong>')
        ->toContain('<span>Processed By</span><strong>'.e($cashier->name).'</strong>')
        ->toMatch('/Paracetamol &times; 25<\/span><strong>UGX 37,512.50<\/strong>.*Amoxicillin &times; 3<\/span><strong>UGX 600<\/strong>/s')
        ->toContain('<span>Total</span><strong>UGX 38,112.50</strong>')
        ->toContain('<p>Cash &middot; Paid UGX 40,000 &middot; Change UGX 1,887.50</p>')
        ->not->toContain('receipt-logo')
        ->not->toContain('receipt-text')
        ->not->toContain('VOID');
});

test('a walk-in sale\'s receipt says Walk-in Customer', function () {
    [$cashier, $organization, $branch] = signedInAs('cashier');
    $receipt = receiptCheckout($cashier, $organization, $branch);

    expect(receiptCard($this->get(route('receipts.show', $receipt))->getContent()))->toContain('<span>Customer</span><strong>Walk-in Customer</strong>');
});

test('the receipt keeps the branch it was issued in after its seller is moved to another branch', function () {
    [$admin, $organization, $main] = signedInAs('admin');
    $main->forceFill(['address' => 'Plot 5 Kampala Road'])->save();
    $second = Branch::factory()->create(['organization_id' => $organization->id, 'name' => 'Second Branch', 'address' => 'Plot 9 Jinja Road']);
    $cashier = userWithRole('cashier', $organization, $main);
    $receipt = receiptCheckout($cashier, $organization, $main);

    $cashier->forceFill(['branch_id' => $second->id])->save();

    $card = receiptCard($this->get(route('receipts.show', $receipt))->assertOk()->getContent());

    expect($card)->toContain('<strong>Main Branch</strong><br>Plot 5 Kampala Road')
        ->toContain('<span>Processed By</span><strong>'.e($cashier->name).'</strong>')
        ->not->toContain('Second Branch')->not->toContain('Jinja Road');
});

test('prices and money come from the sale (a later price change is not shown); names are read as they are now', function () {
    [$cashier, $organization, $branch] = signedInAs('cashier');
    $customer = Customer::factory()->create(['organization_id' => $organization->id, 'name' => 'Grace Nakato']);
    $receipt = receiptCheckout($cashier, $organization, $branch, $customer);

    $receipt->sale->items()->with('medicine')->get()->each(fn ($item) => $item->medicine->forceFill(['selling_price' => '9999.00', 'name' => $item->medicine->name.' Forte'])->save());
    $customer->forceFill(['name' => 'Grace N. Okello'])->save();
    $cashier->forceFill(['name' => 'Renamed Cashier'])->save();

    $card = receiptCard($this->get(route('receipts.show', $receipt))->getContent());

    expect($card)->toContain('Paracetamol Forte &times; 25</span><strong>UGX 37,512.50</strong>')
        ->toContain('Amoxicillin Forte &times; 3</span><strong>UGX 600</strong>')
        ->toContain('<span>Total</span><strong>UGX 38,112.50</strong>')
        ->toContain('<strong>Grace N. Okello</strong>')
        ->toContain('<strong>Renamed Cashier</strong>')
        ->not->toContain('9,999');
});

test('the organization\'s settings give the name, logo, header and footer, read live and escaped, line breaks kept', function () {
    [$cashier, $organization, $branch] = signedInAs('cashier');
    $settings = SystemSetting::factory()->create([
        'organization_id' => $organization->id, 'pharmacy_name' => 'Hope Pharmacy', 'logo_path' => 'logos/hope.png',
        'receipt_header' => "  Plot 9, Jinja Road\nTel 0700 000000  ", 'receipt_footer' => 'Thank you <b>come again</b>',
    ]);
    $receipt = receiptCheckout($cashier, $organization, $branch);

    $html = $this->get(route('receipts.show', $receipt))->assertSee('<title>Receipts | Hope Pharmacy</title>', false)->getContent();

    expect(receiptCard($html))->toContain('<img class="receipt-logo" src="'.e(Storage::url('logos/hope.png')).'" alt="Hope Pharmacy logo">')
        ->toContain('<h1>Hope Pharmacy</h1>')
        ->toContain("<p class=\"receipt-text\">Plot 9, Jinja Road\nTel 0700 000000</p>")
        ->toContain('<p class="receipt-text">Thank you &lt;b&gt;come again&lt;/b&gt;</p>')
        ->not->toContain('<b>come again</b>');

    $settings->forceFill(['pharmacy_name' => 'New Hope Pharmacy', 'logo_path' => null, 'receipt_header' => " \n ", 'receipt_footer' => null])->save();

    expect(receiptCard($this->get(route('receipts.show', $receipt))->getContent()))->toContain('<h1>New Hope Pharmacy</h1>')
        ->not->toContain('receipt-logo')->not->toContain('receipt-text');
});

test('medicine, customer, branch and user names are escaped', function () {
    [$cashier, $organization, $branch] = signedInAs('cashier');
    $branch->forceFill(['name' => '<u>Main</u>', 'address' => '<i>Road</i>', 'phone' => '<s>0700</s>'])->save();
    $cashier->forceFill(['name' => 'Ann <script>alert(1)</script>'])->save();
    $customer = Customer::factory()->create(['organization_id' => $organization->id, 'name' => '<em>Grace</em>']);
    $receipt = receiptCheckout($cashier, $organization, $branch, $customer, ['<b>Para</b>', '<img src=x onerror=alert(1)>']);

    $html = $this->get(route('receipts.show', $receipt))->assertOk()->getContent();

    expect(receiptCard($html))->toContain('&lt;u&gt;Main&lt;/u&gt;')->toContain('&lt;i&gt;Road&lt;/i&gt;')->toContain('&lt;s&gt;0700&lt;/s&gt;')
        ->toContain('Ann &lt;script&gt;alert(1)&lt;/script&gt;')->toContain('&lt;em&gt;Grace&lt;/em&gt;')
        ->toContain('&lt;b&gt;Para&lt;/b&gt;')->toContain('&lt;img src=x onerror=alert(1)&gt;');
    expect($html)->not->toContain('<u>Main</u>')->not->toContain('<i>Road</i>')->not->toContain('<script>alert(1)</script>')
        ->not->toContain('<em>Grace</em>')->not->toContain('<b>Para</b>')->not->toContain('<img src=x');
});
