<?php

namespace App\Services;

use App\Exceptions\SystemSettingRuleViolation;
use App\Models\SystemSetting;
use App\Support\SettingFieldRules;
use Illuminate\Support\Facades\DB;

/**
 * The writes of System Settings (L19, plan D28 decision 6), one method per frozen form.
 *
 * LOCKING: every method is ONE transaction whose first statement locks ONLY the organization's system_settings row
 * (FOR UPDATE). No organization, branch or user row is locked, and that is safe: no stock, sale, purchase or user
 * workflow locks or writes system_settings (they read it without a lock, through ExpiryWarning and Brand), and a save
 * here changes no foreign key, so InnoDB checks no parent row. A transaction that holds one row and waits for nothing
 * else cannot be part of a circle (AGENTS.md section 29). Rounds AS and AT of scripts/concurrency-check.php prove it.
 *
 * OWN COLUMNS ONLY: each method fills only its own form's columns and save() writes only those that differ from the
 * LOCKED row. So two different forms never overwrite each other; the same form saved by two Administrators: the last
 * save wins. Nothing changed: the lock is the only statement, no write (and the controller shows the same toast).
 *
 * No cache is cleared: nothing caches settings. Every reader (Brand, ReceiptBranding, ExpiryWarning through CurrentStock)
 * reads the row on each request, so a change shows on the next page load everywhere.
 */
class SystemSettingService
{
    /**
     * Pharmacy Profile: name, phone, email, address.
     *
     * @param  array{pharmacy_name: string, phone: ?string, email: ?string, address: ?string}  $values
     *
     * @throws SystemSettingRuleViolation
     */
    public function updateProfile(int $organizationId, array $values): void
    {
        $this->saveColumns($organizationId, $values);
    }

    /**
     * Receipt Settings: header and footer.
     *
     * @param  array{receipt_header: ?string, receipt_footer: ?string}  $values
     *
     * @throws SystemSettingRuleViolation
     */
    public function updateReceipt(int $organizationId, array $values): void
    {
        $this->saveColumns($organizationId, $values);
    }

    /**
     * Inventory & Expiry: the expiry warning days.
     *
     * @throws SystemSettingRuleViolation
     */
    public function updateInventory(int $organizationId, int $expiryWarningDays): void
    {
        $this->saveColumns($organizationId, ['expiry_warning_days' => $expiryWarningDays]);
    }

    /**
     * @param  array<string, mixed>  $values  only the columns of one form
     */
    private function saveColumns(int $organizationId, array $values): void
    {
        DB::transaction(function () use ($organizationId, $values): void {
            $settings = $this->lockSettings($organizationId);

            $settings->fill($values);
            $settings->save(); // no write when nothing changed (Eloquent saves dirty columns only)
        }, 3);
    }

    /**
     * The first statement of every transaction here: the organization's settings row, FOR UPDATE. A missing row is
     * refused, never created: the row is created together with its organization (AGENTS.md section 48).
     */
    private function lockSettings(int $organizationId): SystemSetting
    {
        $settings = SystemSetting::forOrganization($organizationId)->lockForUpdate()->first();

        if (! $settings instanceof SystemSetting) {
            throw new SystemSettingRuleViolation(SettingFieldRules::UNAVAILABLE_MESSAGE);
        }

        return $settings;
    }
}
