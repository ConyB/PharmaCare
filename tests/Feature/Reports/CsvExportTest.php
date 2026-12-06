<?php

use App\Models\Customer;
use App\Models\Sale;
use App\Support\CsvExport;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The CSV file format of the report exports (L17C, plan D26): the BOM, the header row, "\r\n", quoting, plain numbers, the
 * formula prefix. The rows of each report are proved in ReportExportReconciliationTest.
 */
beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));   // Africa/Kampala
});

test('a small export is exactly the expected bytes: BOM, header row, \r\n, a quoted field, a prefixed field, money as DECIMAL text', function () {
    [$admin, $organization, $main] = signedInAs('admin');
    $seller = userWithRole('pharmacist', $organization, $main, ['name' => '=Rec Seller']);
    Sale::factory()->create(['organization_id' => $organization->id, 'branch_id' => $main->id, 'user_id' => $seller->id,
        'customer_id' => Customer::factory()->create(['organization_id' => $organization->id, 'name' => 'Okello, James'])->id,
        'sale_reference' => 'SAL-2026-000001', 'sale_date' => '2026-06-15 09:05:00', 'subtotal' => '2500.00', 'total_amount' => '2500.00', 'amount_paid' => '2500.00']);

    $content = $this->get(route('reports.sales.export', ['period' => 'today']))->streamedContent();

    // fputcsv also quotes a field with a space in it; any spreadsheet reads both forms the same.
    expect($content)->toBe("\xEF\xBB\xBF"
        .'Branch,"Sale Reference","Date / Time",Customer,"Processed By",Payment,Total,Status'."\r\n"
        .'"'.$main->name.'",SAL-2026-000001,"2026-06-15 09:05","Okello, James","\'=Rec Seller",Cash,2500.00,Completed'."\r\n");
});

test('a text cell starting like a formula gets a leading apostrophe', function (string $text) {
    expect(CsvExport::cell($text))->toBe("'".$text);
})->with([
    'equals' => '=SUM(A1:A9)',
    'plus' => '+256 700 000000',
    'minus' => '-5',
    'at' => '@cmd',
    'tab' => "\t=1+1",
    'carriage return' => "\r=1+1",
]);

test('a number is never prefixed, and text that does not start like a formula is unchanged', function (string|int $value) {
    expect(CsvExport::cell($value))->toBe($value);
})->with([
    'a negative int' => -5,
    'an int' => 12,
    'money as DECIMAL text' => '2500.00',
    'a date' => '2026-06-15',
    'a date-time' => '2026-06-15 09:05',
    'an empty cell' => '',
    'an equals sign later in the text' => 'A=B',
    'a script tag (written raw, it is not a web page)' => '<script>alert(1)</script>',
]);

test('commas, quotes and line breaks are quoted with doubled quotes; HTML is written raw', function () {
    [, $organization, $main] = signedInAs('admin');
    $seller = userWithRole('pharmacist', $organization, $main, ['name' => "Nakato \"Jo\"\nAchieng"]);
    Sale::factory()->create(['organization_id' => $organization->id, 'branch_id' => $main->id, 'user_id' => $seller->id, 'sale_date' => '2026-06-15 09:05:00',
        'customer_id' => Customer::factory()->create(['organization_id' => $organization->id, 'name' => '<script>alert(1)</script>'])->id]);

    $response = $this->get(route('reports.sales.export', ['period' => 'today']));

    expect($response->streamedContent())->toContain(',"Nakato ""Jo""'."\n".'Achieng",')
        ->toContain(',<script>alert(1)</script>,')
        ->not->toContain('&lt;')
        ->and(csvExportRows($response)[1][4])->toBe("Nakato \"Jo\"\nAchieng");
});

test('every line ends with \r\n, the header row is first and Branch is the first column, also for the current branch', function () {
    [$admin, $organization, $main] = signedInAs('admin');
    Sale::factory()->count(2)->create(['organization_id' => $organization->id, 'branch_id' => $main->id, 'user_id' => $admin->id, 'sale_date' => '2026-06-15 09:05:00']);

    $content = $this->get(route('reports.sales.export', ['period' => 'today']))->streamedContent();
    $lines = explode("\r\n", substr($content, 3));

    expect($lines)->toHaveCount(4)
        ->and(end($lines))->toBe('')
        ->and(preg_match('/(?<!\r)\n/', $content))->toBe(0)
        ->and(str_getcsv($lines[0], ',', '"', ''))->toBe(['Branch', 'Sale Reference', 'Date / Time', 'Customer', 'Processed By', 'Payment', 'Total', 'Status'])
        ->and(str_getcsv($lines[1], ',', '"', '')[0])->toBe($main->name);
});

test('the response is a streamed UTF-8 CSV attachment that is never cached', function () {
    [$admin, $organization, $main] = signedInAs('pharmacist');
    Sale::factory()->create(['organization_id' => $organization->id, 'branch_id' => $main->id, 'user_id' => $admin->id, 'sale_date' => '2026-06-15 09:05:00']);

    $response = $this->get(route('reports.sales.export', ['period' => 'today']));

    $response->assertOk()
        ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
        ->assertHeader('Content-Disposition', 'attachment; filename="sales-current-branch-today-2026-06-15.csv"')
        ->assertHeader('Pragma', 'no-cache');
    expect($response->baseResponse)->toBeInstanceOf(StreamedResponse::class)
        ->and($response->headers->get('Cache-Control'))->toContain('no-store');
});
