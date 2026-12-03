<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Stops one Add Prescription form from recording two prescriptions (a double click, a resend, a back-and-resubmit). The
 * PurchaseSaveToken pattern (read its comment): claim() with the atomic Cache::add, the save in its own transaction,
 * markSaved() only after the commit, release() on any failure. A second request with the same token goes to the
 * prescription the first one saved (only if it is the same user's own), or is told the first is still being saved.
 * The key holds the organization and the user and only a hash of the token.
 */
class PrescriptionSaveToken
{
    public const LENGTH = 40;

    private const PENDING_SECONDS = 120;

    private const SAVED_SECONDS = 86400;

    private const PENDING = 'pending';

    public function __construct(private readonly User $user, private readonly string $token) {}

    public static function issue(): string
    {
        return Str::random(self::LENGTH);
    }

    /** True when this request now owns the token and may save. */
    public function claim(): bool
    {
        return Cache::add($this->key(), self::PENDING, self::PENDING_SECONDS);
    }

    /** Call it only after the prescription is committed. */
    public function markSaved(int $prescriptionId): void
    {
        Cache::put($this->key(), $prescriptionId, self::SAVED_SECONDS);
    }

    /** Call it on every failure of a claimed save. */
    public function release(): void
    {
        Cache::forget($this->key());
    }

    /** The prescription this token already made, or null while it is still being saved (or unknown). */
    public function savedPrescriptionId(): ?int
    {
        $value = Cache::get($this->key());

        return is_int($value) ? $value : null;
    }

    private function key(): string
    {
        return 'prescription-save:'.$this->user->organization_id.':'.$this->user->id.':'.hash('sha256', $this->token);
    }
}
