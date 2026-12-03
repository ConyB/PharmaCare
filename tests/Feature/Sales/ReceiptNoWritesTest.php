<?php

use App\Services\SaleCheckoutService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));   // Africa/Kampala
});

test('the list, the receipt page and the print page write nothing, for a valid and a voided receipt', function () {
    [$admin, $organization, $branch] = signedInAs('admin');
    $medicine = saleMedicine($organization, '1000.00');
    stockBatch($medicine, $branch, 10, '2027-01-31');
    $sale = app(SaleCheckoutService::class)->checkout($admin, $branch, salePayload($branch, [[$medicine, 2]], ['amount_paid' => '5000']));
    $valid = $sale->receipt()->sole();
    $voided = saleWithReceipt($admin, ['status' => 'Cancelled', 'sale_date' => '2026-06-15 09:30:00']);

    $tables = ['receipts', 'sales', 'sale_items', 'sale_item_batches', 'stock_movements', 'medicine_batches'];
    $snapshot = fn (): array => collect($tables)->mapWithKeys(fn (string $table): array => [$table => DB::table($table)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all()])->all();
    $before = $snapshot();

    $statements = statementsOf(function () use ($valid, $voided) {
        $this->get(route('receipts.index'))->assertOk();
        foreach ([$valid, $voided] as $receipt) {
            $this->get(route('receipts.show', $receipt))->assertOk();
            $this->get(route('receipts.print', $receipt));
        }
    });

    expect($snapshot())->toBe($before)
        ->and(collect($statements)->filter(fn (string $sql): bool => preg_match('/^\s*(insert|update|delete|replace)\b/i', $sql) === 1)->all())->toBe([]);
});

test('the receipt controller, policy and branding never write a record', function (string $path) {
    $source = file_get_contents(base_path($path));

    expect($source)->not->toMatch('/->(save|update|delete|forceDelete|create|insert|increment|decrement|forceFill|markVoided)\s*\(/')
        ->not->toMatch('/::(create|insert|update|query\(\)->update)\s*\(/');
})->with(['app/Http/Controllers/ReceiptController.php', 'app/Policies/ReceiptPolicy.php', 'app/Support/ReceiptBranding.php']);
