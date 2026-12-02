<?php

namespace App\Models;

use App\Enums\MovementDirection;
use App\Enums\MovementType;
use Database\Factories\StockMovementFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * One row of the inventory ledger (DATABASE_DESIGN.md section 20). Written in the same transaction as the stock change
 * it records, by the approved workflows only (L10: PurchaseService::receive; L11B: StockAdjustmentService; L12:
 * SaleCheckoutService; L12B: SaleCancellationService). Nothing is mass assignable, and a movement
 * is never edited or deleted: booted() refuses both.
 */
class StockMovement extends Model
{
    /** @use HasFactory<StockMovementFactory> */
    use HasFactory;

    /** reference_type of a movement made by receiving a purchase (the frozen screen's value). */
    public const REFERENCE_PURCHASE = 'Purchase';

    /** reference_type of a movement made by an adjustment, a write-off or Opening Stock (L11B, the frozen screen's value).
     *  Its reference_id is NULL: there is no adjustments table; reference_number holds the ADJ- number. */
    public const REFERENCE_ADJUSTMENT = 'Adjustment';

    /** The note of a receiving movement (the frozen screen's text). */
    public const RECEIVING_NOTE = 'Stock received through controlled purchase receiving.';

    /** reference_type of a movement made by a sale (L12, the frozen screen's value); reference_id is the sale's id and
     *  reference_number its SAL- number. One movement per batch the sale took. */
    public const REFERENCE_SALE = 'Sale';

    /** The note of a sale movement (the frozen sales.js text). */
    public const SALE_NOTE = 'Stock issued through FEFO POS sale.';

    /** The note of a SALE_CANCELLED movement (L12B). Its reference is the cancelled sale (reference_type Sale, its id and
     *  its SAL- number), so searching the number shows the sale and its reversal together. */
    public const SALE_CANCELLED_NOTE = 'Stock returned by sale cancellation.';

    /**
     * The ledger is append-only. This covers every Eloquent save and delete of a movement (save(), update(), delete()
     * on a model). It does NOT cover a query-builder statement such as StockMovement::query()->update([...]), which never
     * loads a model: no code may write one.
     */
    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('A stock movement is never changed.'));
        static::deleting(fn (): never => throw new LogicException('A stock movement is never deleted.'));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'movement_type' => MovementType::class,
            'direction' => MovementDirection::class,
            'quantity' => 'integer',
            'reference_id' => 'integer',
            'occurred_at' => 'datetime',
        ];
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
     * @return BelongsTo<Medicine, $this>
     */
    public function medicine(): BelongsTo
    {
        return $this->belongsTo(Medicine::class);
    }

    /**
     * @return BelongsTo<MedicineBatch, $this>
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(MedicineBatch::class, 'medicine_batch_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Only this organization's movements. Always call it explicitly.
     *
     * @param  Builder<StockMovement>  $query
     * @return Builder<StockMovement>
     */
    public function scopeForOrganization(Builder $query, Organization|int $organization): Builder
    {
        return $query->where('organization_id', $organization instanceof Organization ? $organization->getKey() : $organization);
    }

    /**
     * Only this branch's movements. Use it together with forOrganization().
     *
     * @param  Builder<StockMovement>  $query
     * @return Builder<StockMovement>
     */
    public function scopeInBranch(Builder $query, Branch|int $branch): Builder
    {
        return $query->where('branch_id', $branch instanceof Branch ? $branch->getKey() : $branch);
    }
}
