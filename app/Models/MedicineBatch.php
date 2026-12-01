<?php

namespace App\Models;

use App\Enums\ExpiryStatus;
use Carbon\CarbonInterface;
use Database\Factories\MedicineBatchFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A batch: the physical stock of ONE medicine in ONE branch, as it was received. Medicine is not Batch: the batch
 * number, expiry, quantities and cost live here, never on the medicine. Nothing is mass assignable: PurchaseService sets
 * every column itself (organization, branch and supplier from the purchase, never from a request). quantity_remaining
 * is the authoritative balance; L10 never reduces it. Expired and depleted are derived, never stored.
 */
class MedicineBatch extends Model
{
    /** @use HasFactory<MedicineBatchFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity_received' => 'integer',
            'quantity_remaining' => 'integer',
            // A string such as "25000.50": money is never a float.
            'purchase_cost' => 'decimal:2',
            'manufacture_date' => 'date',
            'expiry_date' => 'date',
            'received_date' => 'date',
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
     * @return BelongsTo<PurchaseItem, $this>
     */
    public function purchaseItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseItem::class);
    }

    /**
     * @return BelongsTo<Supplier, $this>
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /**
     * @return HasMany<StockMovement, $this>
     */
    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    /**
     * Only this organization's batches. Always call it explicitly.
     *
     * @param  Builder<MedicineBatch>  $query
     * @return Builder<MedicineBatch>
     */
    public function scopeForOrganization(Builder $query, Organization|int $organization): Builder
    {
        return $query->where('organization_id', $organization instanceof Organization ? $organization->getKey() : $organization);
    }

    /**
     * Only this branch's batches (batches are branch-owned). Use it together with forOrganization().
     *
     * @param  Builder<MedicineBatch>  $query
     * @return Builder<MedicineBatch>
     */
    public function scopeInBranch(Builder $query, Branch|int $branch): Builder
    {
        return $query->where('branch_id', $branch instanceof Branch ? $branch->getKey() : $branch);
    }

    public function expiryStatus(CarbonInterface $today, int $warningDays): ExpiryStatus
    {
        return ExpiryStatus::of($this->expiry_date, $today, $warningDays);
    }
}
