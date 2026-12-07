<?php

// SystemSettingService locks ONLY the organization's settings row, as its first statement (L19, plan D28 decision 6;
// AGENTS.md section 29). No organization, branch or user row is read under a lock.

use App\Exceptions\SystemSettingRuleViolation;
use App\Models\Organization;
use App\Models\SystemSetting;
use App\Services\SystemSettingService;
use App\Support\SettingFieldRules;

beforeEach(function () {
    [, $this->organization, , $this->settings] = signedInSettingsAdministrator(['pharmacy_name' => 'Old Name', 'expiry_warning_days' => 30]);
});

/** The locking reads among the statements. */
function settingsLocks(array $statements): array
{
    return array_values(array_filter($statements, fn (string $sql): bool => str_contains($sql, 'for update') || str_contains($sql, 'for share') || str_contains($sql, 'lock in share mode')));
}

test('each save locks only the settings row, as its first statement, then writes only that row', function (Closure $save) {
    $statements = statementsOf(fn () => $save(app(SystemSettingService::class), $this->organization->id));

    expect(settingsLocks($statements))->toBe([$statements[0]])
        ->and($statements[0])->toContain('from `system_settings`')->toContain('`organization_id` = ?')->toContain('for update')
        ->and($statements)->toHaveCount(2)
        ->and($statements[1])->toStartWith('update `system_settings`')
        ->and(implode("\n", $statements))->not->toContain('`organizations`')->not->toContain('`branches`')->not->toContain('`users`');
})->with([
    'profile' => [fn (SystemSettingService $service, int $id) => $service->updateProfile($id, ['pharmacy_name' => 'New Name', 'phone' => null, 'email' => null, 'address' => null])],
    'receipt' => [fn (SystemSettingService $service, int $id) => $service->updateReceipt($id, ['receipt_header' => 'Header', 'receipt_footer' => 'Footer'])],
    'inventory' => [fn (SystemSettingService $service, int $id) => $service->updateInventory($id, 60)],
]);

test('nothing changed: the lock is the only statement and the row is not written', function () {
    $before = settingsRow($this->settings);

    $statements = statementsOf(fn () => app(SystemSettingService::class)->updateInventory($this->organization->id, 30));

    expect($statements)->toHaveCount(1)->and($statements[0])->toContain('for update')
        ->and(settingsRow($this->settings))->toBe($before);
});

test('an organization without a settings row is refused and no row is created', function () {
    $organization = Organization::factory()->create();

    expect(fn () => app(SystemSettingService::class)->updateInventory($organization->id, 60))
        ->toThrow(SystemSettingRuleViolation::class, SettingFieldRules::UNAVAILABLE_MESSAGE)
        ->and(SystemSetting::query()->where('organization_id', $organization->id)->exists())->toBeFalse();
});
