<?php

// The expiry warning days saved on System Settings reach every expiry reader on the next page load (L19, plan D28):
// every one of them reads system_settings.expiry_warning_days through CurrentStock, and nothing caches it. A batch 45
// Kampala days out is Safe at 30 days and Expiring Soon at 60.

use App\Models\Medicine;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));   // Africa/Kampala
    [$this->admin, $this->organization, $this->main, $this->settings] = signedInSettingsAdministrator(['expiry_warning_days' => 30]);
    $this->pharmacist = userWithRole('pharmacist', $this->organization, $this->main);
    $this->medicine = Medicine::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Far Off Med']);
    $this->batch = stockBatch($this->medicine, $this->main, 9, '2026-07-30', ['batch_number' => 'FAR-45']);   // 15 June + 45 days
});

/**
 * What every expiry reader shows for the one batch, as the Administrator (and the Pharmacist for their dashboard).
 *
 * @return array<string, mixed>
 */
function expiryReaders(object $test): array
{
    $test->actingAs($test->pharmacist);
    $pharmacistDashboard = $test->get(route('dashboard'))->getContent();
    $test->actingAs($test->admin);

    $adminDashboard = $test->get(route('dashboard'))->getContent();
    $alerts = $test->get(route('alerts.expiry'))->getContent();
    $report = $test->get(route('reports.expiry'))->getContent();
    $export = $test->get(route('reports.expiry.export'));
    $stock = $test->get(route('stock.index'))->getContent();

    return [
        'alerts row' => str_contains($alerts, '<span class="reference">FAR-45</span>'),
        'alerts card' => preg_match('#<div><span>Expiring Soon</span><strong>(\d+)</strong>#', $alerts, $match) ? $match[1] : 'missing',
        'admin dashboard card' => statCardValue($adminDashboard, 'Expiring Batches'),
        'admin dashboard alert' => preg_match('#<strong>(\d+) Expiring Soon</strong>#', $adminDashboard, $match) ? $match[1] : 'missing',
        'pharmacist dashboard card' => statCardValue($pharmacistDashboard, 'Expiring Batches'),
        'pharmacist dashboard row' => str_contains($pharmacistDashboard, '<span class="reference">FAR-45</span>'),
        'report row' => str_contains($report, 'FAR-45'),
        'report card' => statCardValue($report, 'Affected Batches'),
        'export' => $export->isRedirect() ? 'no rows' : collect(csvExportRows($export))->contains(fn (array $row): bool => in_array('FAR-45', $row, true)),
        'overview card' => statCardValue($test->get(route('reports.index'))->getContent(), 'Expiry Alerts'),
        'medicines card' => preg_match('#<span class="stat-label">Expiring Batches</span><strong class="stat-value">(\d+)</strong><span class="stat-note">Within (\d+) days</span>#', $test->get(route('medicines.index'))->getContent(), $match) ? $match[1].' within '.$match[2] : 'missing',
        'current stock card' => statCardValue($stock, 'Expiring Batches'),
        'current stock risk' => preg_match('#Far Off Med.*?<span class="badge-status (\w+)">(?:Safe|Expiring Soon)</span></td>#s', $stock, $match) ? $match[1] : 'missing',
        'stock details badge' => str_contains($test->get(route('stock.show', $test->medicine))->getContent(), '<span class="badge-status warning">Expiring Soon</span>'),
    ];
}

test('saving 60 warning days turns a batch 45 days out from Safe to Expiring Soon on every expiry reader', function () {
    expect(expiryReaders($this))->toBe([
        'alerts row' => false, 'alerts card' => '0', 'admin dashboard card' => '0', 'admin dashboard alert' => '0',
        'pharmacist dashboard card' => '0', 'pharmacist dashboard row' => false, 'report row' => false, 'report card' => '0',
        'export' => 'no rows', 'overview card' => '0', 'medicines card' => '0 within 30', 'current stock card' => '0',
        'current stock risk' => 'success', 'stock details badge' => false,
    ]);

    $this->put(route('settings.inventory.update'), ['expiry_warning_days' => '60'])->assertSessionHas('toast.type', 'success');

    expect(expiryReaders($this))->toBe([
        'alerts row' => true, 'alerts card' => '1', 'admin dashboard card' => '1', 'admin dashboard alert' => '1',
        'pharmacist dashboard card' => '1', 'pharmacist dashboard row' => true, 'report row' => true, 'report card' => '1',
        'export' => true, 'overview card' => '1', 'medicines card' => '1 within 60', 'current stock card' => '1',
        'current stock risk' => 'warning', 'stock details badge' => true,
    ]);
});

test('saving the warning days writes system_settings and nothing else; the batch is not touched', function () {
    $batchBefore = (array) DB::table('medicine_batches')->where('id', $this->batch->id)->first();

    $statements = statementsOf(fn () => $this->put(route('settings.inventory.update'), ['expiry_warning_days' => '60']));
    $writes = array_values(array_filter($statements, fn (string $sql): bool => preg_match('/^\s*(insert|update|delete|replace)\b/i', $sql) === 1));

    expect($writes)->toHaveCount(1)
        ->and($writes[0])->toStartWith('update `system_settings`')
        ->and((array) DB::table('medicine_batches')->where('id', $this->batch->id)->first())->toBe($batchBefore)
        ->and(settingsRow($this->settings)['expiry_warning_days'])->toBe(60);
});
