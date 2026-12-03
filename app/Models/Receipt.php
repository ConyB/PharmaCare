<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\ReceiptFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * The receipt of one sale (DATABASE_DESIGN.md section 27), created inside the checkout transaction with the sale's
 * organization and branch, which never change. Shown and printed read-only by ReceiptController (L13, plan D22). Nothing is mass assignable; a receipt
 * is never edited or deleted, with ONE approved exception (L12B, plan D21): markVoided(), called only by
 * SaleCancellationService when its sale is cancelled, sets voided_at once. The number is never reused.
 */
class Receipt extends Model
{
    /** @use HasFactory<ReceiptFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::updating(function (Receipt $receipt): void {
            if (! $receipt->isVoidingChange()) {
                throw new LogicException('A receipt is never changed, except by voiding it (Receipt::markVoided()).');
            }
        });
        static::deleting(fn (): never => throw new LogicException('A receipt is never deleted.'));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'issued_at' => 'datetime',
            'voided_at' => 'datetime',
        ];
    }

    /**
     * THE ONE APPROVED CHANGE TO A RECEIPT (L12B, plan D21): its sale was cancelled. Called only by
     * SaleCancellationService, in the cancellation's transaction, on the receipt row it locked FOR UPDATE.
     *
     * @throws LogicException when the receipt is already void
     */
    public function markVoided(CarbonInterface $at): void
    {
        if ($this->isVoided()) {
            throw new LogicException('This receipt is already void.');
        }

        $this->voided_at = $at;
        $this->save();
    }

    public function isVoided(): bool
    {
        return $this->voided_at !== null;
    }

    /** What the updating guard lets through: voided_at set for the first time, nothing else. */
    private function isVoidingChange(): bool
    {
        return $this->getOriginal('voided_at') === null
            && $this->voided_at !== null
            && array_diff(array_keys($this->getDirty()), ['voided_at', 'updated_at']) === [];
    }

    /**
     * @return BelongsTo<Organization, $this>
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * @return BelongsTo<Sale, $this>
     */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    /**
     * Only this organization's receipts. Always call it explicitly.
     *
     * @param  Builder<Receipt>  $query
     * @return Builder<Receipt>
     */
    public function scopeForOrganization(Builder $query, Organization|int $organization): Builder
    {
        return $query->where('organization_id', $organization instanceof Organization ? $organization->getKey() : $organization);
    }

    /**
     * Only this branch's receipts. Use it together with forOrganization().
     *
     * @param  Builder<Receipt>  $query
     * @return Builder<Receipt>
     */
    public function scopeInBranch(Builder $query, Branch|int $branch): Builder
    {
        return $query->where('branch_id', $branch instanceof Branch ? $branch->getKey() : $branch);
    }
}
