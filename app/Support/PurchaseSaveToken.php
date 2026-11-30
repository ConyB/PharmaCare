<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Stops one New Purchase form from creating two purchases (a double click, a resend, a back-and-resubmit, two tabs of
 * the same form). Every time the form is shown it carries a fresh random token. Saving works like this:
 *
 *   1. claim()      takes the token with Cache::add, which is atomic, so only ONE request can own it.
 *   2. the save     PurchaseService creates the purchase in its own transaction.
 *   3. markSaved()  only AFTER the commit, remembers which purchase the token made.
 *   4. release()    on ANY failure, so the user can fix the form and send it again.
 *
 * A second request with the same token does not claim it: it is sent to the purchase the first one saved (only if that
 * purchase is the same user's own), or told the first one is still being saved. The key holds the organization and the
 * user, so a token is never shared and a user can never be sent to somebody else's purchase.
 *
 * A saved token is remembered for 24 hours, far longer than a form can live (the session lasts 120 minutes). A request
 * that dies mid-save leaves the token "pending" for 2 minutes, then it can be used again. The cache is the database
 * store on Laravel Cloud, so it is shared by every replica. What this does NOT stop: two forms opened separately (two
 * tokens) and saved separately make two purchases: that cannot be told apart from two real purchases.
 */
class PurchaseSaveToken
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

    public static function isWellFormed(mixed $token): bool
    {
        return is_string($token) && preg_match('/^[A-Za-z0-9]{'.self::LENGTH.'}$/', $token) === 1;
    }

    /** True when this request now owns the token and may save. */
    public function claim(): bool
    {
        return Cache::add($this->key(), self::PENDING, self::PENDING_SECONDS);
    }

    /** Call it only after the purchase is committed. */
    public function markSaved(int $purchaseId): void
    {
        Cache::put($this->key(), $purchaseId, self::SAVED_SECONDS);
    }

    /** Call it on every failure of a claimed save. */
    public function release(): void
    {
        Cache::forget($this->key());
    }

    /** The purchase this token already made, or null while it is still being saved (or unknown). */
    public function savedPurchaseId(): ?int
    {
        $value = Cache::get($this->key());

        return is_int($value) ? $value : null;
    }

    /** The token itself is never stored: only its hash, with the organization and the user. */
    private function key(): string
    {
        return 'purchase-save:'.$this->user->organization_id.':'.$this->user->id.':'.hash('sha256', $this->token);
    }
}
