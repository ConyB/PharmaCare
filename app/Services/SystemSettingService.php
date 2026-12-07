<?php

namespace App\Services;

use App\Exceptions\SystemSettingRuleViolation;
use App\Models\SystemSetting;
use App\Support\Brand;
use App\Support\SettingFieldRules;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The writes of System Settings (L19, plan D28 decision 6), one method per frozen form (Branding has two: replace and
 * remove the logo).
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
     * Branding: store the new logo, point the row at it, then delete the old file.
     *
     * Order matters. The file is stored FIRST, outside the transaction (a slow upload to a bucket must not hold the row
     * lock), under a new random name, so no page can show a half-written file: pages keep the old address until the
     * commit. If anything after that fails (the row is missing, the save throws, the transaction gives up), the new file
     * is deleted and the old logo stays. The old file is deleted only AFTER the commit, so a rollback never leaves the row
     * pointing at a deleted file; a failed delete only leaves an unused file behind (logged, never an error for the user).
     *
     * @throws SystemSettingRuleViolation
     */
    public function replaceLogo(int $organizationId, UploadedFile $file): void
    {
        $disk = Brand::logoDisk();

        try {
            $newPath = $disk->putFile('logos/'.$organizationId, $file);
        } catch (Throwable $exception) {
            report($exception);
            $newPath = false;
        }

        if (! is_string($newPath) || $newPath === '') {
            throw new SystemSettingRuleViolation(SettingFieldRules::LOGO_SAVE_FAILED_MESSAGE);
        }

        try {
            $oldPath = DB::transaction(function () use ($organizationId, $newPath): ?string {
                $settings = $this->lockSettings($organizationId);
                $oldPath = $settings->logo_path;

                $settings->logo_path = $newPath;
                $settings->save();

                return $oldPath;
            }, 3);
        } catch (Throwable $exception) {
            $this->deleteLogoFile($disk, $organizationId, $newPath);

            throw $exception;
        }

        if (is_string($oldPath) && $oldPath !== $newPath) {
            $this->deleteLogoFile($disk, $organizationId, $oldPath);
        }
    }

    /**
     * Remove Logo: the row forgets the logo, then the file is deleted (after the commit, as in replaceLogo()). No logo:
     * nothing is written and nothing deleted (the controller shows the same toast).
     *
     * @throws SystemSettingRuleViolation
     */
    public function removeLogo(int $organizationId): void
    {
        $oldPath = DB::transaction(function () use ($organizationId): ?string {
            $settings = $this->lockSettings($organizationId);
            $oldPath = $settings->logo_path;

            if (! is_string($oldPath) || $oldPath === '') {
                return null;
            }

            $settings->logo_path = null;
            $settings->save();

            return $oldPath;
        }, 3);

        if ($oldPath !== null) {
            $this->deleteLogoFile(Brand::logoDisk(), $organizationId, $oldPath);
        }
    }

    /**
     * Deletes a logo file of this organization, never failing the request. Only a path inside the organization's own
     * logos/<id>/ folder is ever deleted: a logo_path that points anywhere else (set by hand, or by an older build) is
     * left alone, so no save here can delete a file it did not store.
     */
    private function deleteLogoFile(Filesystem $disk, int $organizationId, string $path): void
    {
        if (! str_starts_with($path, 'logos/'.$organizationId.'/') || str_contains($path, '..')) {
            Log::warning('An old pharmacy logo outside the organization\'s logo folder was not deleted.', ['organization_id' => $organizationId, 'path' => $path]);

            return;
        }

        try {
            $deleted = $disk->delete($path);
        } catch (Throwable $exception) {
            report($exception);
            $deleted = false;
        }

        if (! $deleted) {
            Log::warning('An old pharmacy logo file could not be deleted.', ['organization_id' => $organizationId, 'path' => $path]);
        }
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
