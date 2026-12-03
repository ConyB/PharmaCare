<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Enums\SaleCancellationReason;
use App\Enums\SaleStatus;
use Carbon\CarbonInterface;
use Database\Factories\SaleFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

/**
 * A sale header (DATABASE_DESIGN.md section 24). It belongs to ONE branch for its whole life. Written only by
 * SaleCheckoutService (L12), in the same transaction as its items, allocations, movements and receipt. Nothing is mass
 * assignable, and a sale is never edited or deleted: booted() refuses both, with ONE approved exception (L12B, plan
 * D21): markCancelled(), called only by SaleCancellationService, turns a Completed sale into a Cancelled one and sets
 * nothing but the status and the four cancellation columns.
 */
class Sale extends Model
{
    /** @use HasFactory<SaleFactory> */
    use HasFactory;

    /** The only columns a cancellation may change (updated_at moves with any save). */
    private const CANCELLATION_COLUMNS = ['status', 'cancelled_by', 'cancelled_at', 'cancellation_reason', 'cancellation_note', 'updated_at'];

    /**
     * A sale is history. This covers every Eloquent save and delete of an existing sale; a query-builder update or delete
     * is never written either (a test scans app/). The one save let through is the cancellation, and only when it is
     * exactly that: Completed to Cancelled, with who, when and why set, and no other column touched.
     */
    protected static function booted(): void
    {
        static::updating(function (Sale $sale): void {
            if (! $sale->isCancellationChange()) {
                throw new LogicException('A sale is never changed, except by its cancellation (Sale::markCancelled()).');
            }
        });
        static::deleting(fn (): never => throw new LogicException('A sale is never deleted.'));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sale_date' => 'datetime',
            // Strings such as "25000.50": money is never a float.
            'subtotal' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'amount_paid' => 'decimal:2',
            'change_amount' => 'decimal:2',
            'payment_method' => PaymentMethod::class,
            'status' => SaleStatus::class,
            'cancelled_at' => 'datetime',
            'cancellation_reason' => SaleCancellationReason::class,
        ];
    }

    /**
     * THE ONE APPROVED CHANGE TO A SALE (L12B, plan D21). Called only by SaleCancellationService, inside its transaction,
     * on the sale row it locked FOR UPDATE, after every rule passed (a test checks no other code calls it).
     *
     * @throws LogicException when the sale is not Completed
     */
    public function markCancelled(User $by, SaleCancellationReason $reason, ?string $note, CarbonInterface $at): void
    {
        if (! $this->isCompleted()) {
            throw new LogicException('Only a Completed sale can be cancelled.');
        }

        $this->status = SaleStatus::Cancelled;
        $this->cancelled_by = $by->id;
        $this->cancelled_at = $at;
        $this->cancellation_reason = $reason;
        $this->cancellation_note = $note;
        $this->save();
    }

    /** What the updating guard lets through: exactly a cancellation, nothing else. */
    private function isCancellationChange(): bool
    {
        return $this->getOriginal('status') === SaleStatus::Completed
            && $this->status === SaleStatus::Cancelled
            && $this->cancelled_by !== null
            && $this->cancelled_at !== null
            && $this->cancellation_reason !== null
            && array_diff(array_keys($this->getDirty()), self::CANCELLATION_COLUMNS) === [];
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
     * NULL for a walk-in sale.
     *
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * The user who processed the sale ("Processed By").
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The prescription this sale dispensed (L14), NULL for a normal sale. Set in the sale's insert, never changed.
     *
     * @return BelongsTo<Prescription, $this>
     */
    public function prescription(): BelongsTo
    {
        return $this->belongsTo(Prescription::class);
    }

    /**
     * The Administrator who cancelled the sale (NULL while it is Completed).
     *
     * @return BelongsTo<User, $this>
     */
    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    /**
     * @return HasMany<SaleItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(SaleItem::class)->orderBy('id');
    }

    /**
     * @return HasOne<Receipt, $this>
     */
    public function receipt(): HasOne
    {
        return $this->hasOne(Receipt::class);
    }

    /**
     * Only this organization's sales. Always call it explicitly.
     *
     * @param  Builder<Sale>  $query
     * @return Builder<Sale>
     */
    public function scopeForOrganization(Builder $query, Organization|int $organization): Builder
    {
        return $query->where('organization_id', $organization instanceof Organization ? $organization->getKey() : $organization);
    }

    /**
     * Only this branch's sales (sales are branch-owned). Use it together with forOrganization().
     *
     * @param  Builder<Sale>  $query
     * @return Builder<Sale>
     */
    public function scopeInBranch(Builder $query, Branch|int $branch): Builder
    {
        return $query->where('branch_id', $branch instanceof Branch ? $branch->getKey() : $branch);
    }

    public function isCompleted(): bool
    {
        return $this->status === SaleStatus::Completed;
    }

    /** "Walk-in Customer" when the sale has no customer (the frozen customerName()). */
    public function customerName(): string
    {
        return $this->customer?->name ?? 'Walk-in Customer';
    }
}
