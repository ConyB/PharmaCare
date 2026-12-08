<?php

// A settings change reaches every reader on the next page load and never changes history (L19, plan D28; ROADMAP L13
// note: receipt branding is read LIVE, D22 decision 1). Old receipts keep their numbers, money, branch and items.

use App\Models\Receipt;
use App\Models\User;
use App\Services\SaleCheckoutService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));   // Africa/Kampala
});

/** A real checkout (L12) by the Administrator in their working branch; its receipt. */
function settingsCheckout(User $admin): Receipt
{
    $medicine = saleMedicine($admin->organization, '1500.50', ['name' => 'Paracetamol']);
    stockBatch($medicine, $admin->branch, 20, '2027-12-31');

    return app(SaleCheckoutService::class)->checkout($admin, $admin->branch, salePayload($admin->branch, [[$medicine, 3]], ['amount_paid' => '5000']))->receipt()->sole();
}

/** Every history table that a settings change must never touch, as stored. */
function historyTables(): array
{
    return collect(['branches', 'sales', 'sale_items', 'sale_item_batches', 'receipts', 'medicine_batches', 'stock_movements', 'medicines', 'organizations'])
        ->mapWithKeys(fn (string $table): array => [$table => DB::table($table)->orderBy('id')->get()->map(fn ($row): array => (array) $row)->all()])
        ->all();
}

test('a new pharmacy name shows in the sidebar, the titles, the sign-in page, the reports print header and footer and on the receipt pages', function () {
    [$admin] = signedInSettingsAdministrator(['pharmacy_name' => 'Old Name']);
    $receipt = settingsCheckout($admin);

    $this->put(route('settings.profile.update'), ['pharmacy_name' => 'Hope & "Care" Pharmacy']);
    $escaped = 'Hope &amp; &quot;Care&quot; Pharmacy';

    expect($this->get(route('settings.edit'))->getContent())->toContain('<title>System Settings | '.$escaped.'</title>')
        ->toContain('<span class="brand-copy"><strong>'.$escaped.'</strong>')
        ->and($this->get(route('dashboard'))->getContent())->toContain('<title>Dashboard | '.$escaped.'</title>')
        ->and($this->get(route('reports.inventory'))->getContent())->toContain('<h2>'.$escaped.' · Inventory Report</h2>')
        ->toContain('<footer class="report-print-footer">'.$escaped.' · Generated operational report</footer>')
        ->and($this->get(route('receipts.show', $receipt))->getContent())->toContain('<h1>'.$escaped.'</h1>')
        ->and($this->get(route('receipts.print', $receipt))->getContent())->toContain('<h1>'.$escaped.'</h1>')->not->toContain('Old Name');

    auth()->logout();
    expect($this->get(route('login'))->getContent())->toContain('<strong>'.$escaped.'</strong>')->not->toContain('Old Name');
});

test('a new header and footer show on the receipt page and the print page, escaped, line breaks kept', function () {
    [$admin] = signedInSettingsAdministrator();
    $receipt = settingsCheckout($admin);

    $this->put(route('settings.receipt.update'), ['receipt_header' => "Plot 9\r\nJinja Road", 'receipt_footer' => '<b>Come again</b>']);

    foreach ([route('receipts.show', $receipt), route('receipts.print', $receipt)] as $page) {
        expect($this->get($page)->getContent())->toContain("<p class=\"receipt-text\">Plot 9\nJinja Road</p>")
            ->toContain('<p class="receipt-text">&lt;b&gt;Come again&lt;/b&gt;</p>')
            ->not->toContain('<b>Come again</b>');
    }
});

test('settings changes never change a receipt, a sale, its items, batches, movements, branches or medicines', function () {
    [$admin] = signedInSettingsAdministrator(['pharmacy_name' => 'Old Name', 'expiry_warning_days' => 30]);
    settingsCheckout($admin);
    $before = historyTables();

    $this->put(route('settings.profile.update'), ['pharmacy_name' => 'New Name', 'phone' => '0700 123456', 'email' => 'new@shop.test', 'address' => 'New road'])->assertSessionHasNoErrors();
    $this->put(route('settings.receipt.update'), ['receipt_header' => 'New header', 'receipt_footer' => 'New footer'])->assertSessionHasNoErrors();
    $this->put(route('settings.inventory.update'), ['expiry_warning_days' => '90'])->assertSessionHasNoErrors();

    expect(historyTables())->toBe($before);
});
