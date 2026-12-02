<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Enums\SaleStatus;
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
 * assignable, and a sale is never edited or deleted: booted() refuses both (L12B cancellation will be the one approved
 * change, decided before L12B).
 */
class Sale extends Model
{
    /** @use HasFactory<SaleFactory> */
    use HasFactory;

    /**
     * A sale is history. This covers every Eloquent save and delete of an existing sale; a query-builder update or delete
     * is never written either (a test scans app/).
     */
    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('A sale is never changed.'));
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
