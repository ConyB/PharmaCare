<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Stops one Adjust / Write Off or Record Opening Stock form from saving twice (a double click, a resend, two tabs of the
 * same page). It works exactly like PurchaseSaveToken, with its own name and key so the two never mix:
 *
 *   1. claim()      takes the token with Cache::add, which is atomic, so only ONE request can own it.
 *   2. the save     StockAdjustmentService writes the movement in its own transaction.
 *   3. markSaved()  only AFTER the commit, remembers which movement the token made.
 *   4. release()    on ANY failure, so the corrected form can be sent again.
 *
 * The key holds the organization and the user, and only the token's hash. A saved token is remembered for 24 hours, a
 * pending one for 2 minutes. Two forms opened separately (two page loads, two tokens) are two separate actions.
 */
class StockAdjustmentToken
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

    /** Call it only after the movement is committed. */
    public function markSaved(int $movementId): void
    {
        Cache::put($this->key(), $movementId, self::SAVED_SECONDS);
    }

    /** Call it on every failure of a claimed save. */
    public function release(): void
    {
        Cache::forget($this->key());
    }

    /** The movement this token already made, or null while it is still being saved (or unknown). */
    public function savedMovementId(): ?int
    {
        $value = Cache::get($this->key());

        return is_int($value) ? $value : null;
    }

    private function key(): string
    {
        return 'stock-adjustment:'.$this->user->organization_id.':'.$this->user->id.':'.hash('sha256', $this->token);
    }
}
