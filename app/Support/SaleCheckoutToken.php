<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Stops one Point of Sale form from completing two sales (a double click on Complete Sale, a resend, two tabs of the
 * same page). It works exactly like StockAdjustmentToken and PurchaseSaveToken, with its own name and key so they never
 * mix (plan D20):
 *
 *   1. claim()      takes the token with Cache::add, which is atomic, so only ONE request can own it.
 *   2. the sale     SaleCheckoutService completes it in its own transaction.
 *   3. markSaved()  only AFTER the commit, remembers which sale the token made.
 *   4. release()    on ANY failure, so the corrected cart can be sent again.
 *
 * The key holds the organization and the user, and only the token's hash, so a second request can only ever be sent to
 * the same user's own sale. A completed token is remembered for 24 hours, a pending one for 2 minutes. Every load of the
 * Point of Sale gives a new token: two pages opened separately are two separate sales.
 */
class SaleCheckoutToken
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

    /** True when this request now owns the token and may complete the sale. */
    public function claim(): bool
    {
        return Cache::add($this->key(), self::PENDING, self::PENDING_SECONDS);
    }

    /** Call it only after the sale is committed. */
    public function markSaved(int $saleId): void
    {
        Cache::put($this->key(), $saleId, self::SAVED_SECONDS);
    }

    /** Call it on every failure of a claimed checkout. */
    public function release(): void
    {
        Cache::forget($this->key());
    }

    /** The sale this token already completed, or null while it is still being saved (or unknown). */
    public function savedSaleId(): ?int
    {
        $value = Cache::get($this->key());

        return is_int($value) ? $value : null;
    }

    private function key(): string
    {
        return 'sale-checkout:'.$this->user->organization_id.':'.$this->user->id.':'.hash('sha256', $this->token);
    }
}
