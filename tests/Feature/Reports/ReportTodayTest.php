<?php

use App\Models\Branch;
use App\Models\Medicine;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

test('one "today" per request: a report built across midnight measures every branch on the same day', function (string $route, array $expect) {
    [, $organization, $main] = signedInAs('admin');
    $second = Branch::factory()->create(['organization_id' => $organization->id, 'name' => 'Second Branch']);
    $medicine = Medicine::factory()->create(['organization_id' => $organization->id, 'reorder_level' => 10]);
    stockBatch($medicine, $main, 4, '2026-06-14', ['batch_number' => 'MID-MAIN']);       // its last saleable day is the 14th
    stockBatch($medicine, $second, 3, '2026-06-14', ['batch_number' => 'MID-SECOND']);
    $this->get(route($route));   // loads the user's role and organization before the clock trick
    $this->travelTo(Carbon::parse('2026-06-14 23:59:59'));

    // DB::listen runs after every SQL statement. CurrentStock::forRequest() reads "today" first and then the warning days
    // from system_settings; right after that query the clock moves past midnight (once). Every branch of the scope must
    // still be measured on the 14th (forBranch() copies the day), or the branches would disagree.
    $moved = false;
    DB::listen(function ($query) use (&$moved) {
        if (! $moved && str_contains($query->sql, 'expiry_warning_days')) {
            $moved = true;
            $this->travelTo(Carbon::parse('2026-06-15 00:00:01'));
        }
    });

    $html = $this->get(route($route, ['scope' => 'all']))->assertOk()->getContent();

    expect($moved)->toBeTrue()
        ->and($html)->toContain('<span><strong>As of:</strong> 14 Jun 2026</span>')
        // "Generated" is the one clock read, made after the figures' "today": it may name the next day.
        ->toContain('<span><strong>Generated:</strong> 15 Jun 2026 12:00 AM</span>');
    foreach ($expect as $label => $value) {
        expect(statCardValue($html, $label))->toBe($value);
    }
})->with([
    'inventory' => ['reports.inventory', ['Saleable Units' => '7', 'Physical Units' => '7', 'Low Stock' => '2', 'Out of Stock' => '0']],
    'low stock' => ['reports.low-stock', ['Low Stock' => '2', 'Out of Stock' => '0', 'Affected Branches' => '2']],
    'expiry' => ['reports.expiry', ['Expired Batches' => '0', 'Expiring Soon' => '2', 'Units at Risk' => '7', 'Affected Batches' => '2']],
]);

test('the reports read "today" only through CurrentStock; the controller reads the clock once, for Generated', function () {
    // L17C: CsvExport formats the dates it is handed and never reads the clock (the file name uses CurrentStock's today).
    foreach (['app/Support/StockReports.php', 'app/Support/ReportScope.php', 'app/Support/CsvExport.php', ...array_map(fn (string $file): string => 'resources/views/reports/'.basename($file), glob(resource_path('views/reports/*.blade.php')))] as $path) {
        expect(file_get_contents(base_path($path)))->not->toMatch('/\b(today|now)\s*\(/')->not->toContain('Carbon');
    }

    expect(preg_match_all('/\b(today|now)\s*\(/', file_get_contents(app_path('Http/Controllers/ReportController.php'))))->toBe(1);

    // The L17B classes work with the CarbonImmutable "today" they are handed (the type appears), but never read the clock:
    // no today() / now() call and no static Carbon method (Carbon::today(), CarbonImmutable::now()...).
    foreach (['app/Support/ReportPeriod.php', 'app/Support/PeriodReports.php'] as $path) {
        expect(file_get_contents(base_path($path)))->not->toMatch('/\b(today|now)\s*\(/')->not->toMatch('/Carbon\w*::/');
    }
});
