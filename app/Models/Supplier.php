<?php

namespace App\Models;

use App\Enums\RecordStatus;
use Database\Factories\SupplierFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A supplier of the organization, shared by all its branches. `organization_id` and `status` are not fillable: the
 * server sets them (addTo() and SupplierService). Suppliers are deactivated, never deleted (purchases refer to them with a restrictive foreign key).
 */
#[Fillable(['name', 'contact_person', 'phone', 'email', 'address', 'notes'])]
class Supplier extends Model
{
    /** @use HasFactory<SupplierFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => RecordStatus::class,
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
     * @return HasMany<Purchase, $this>
     */
    public function purchases(): HasMany
    {
        return $this->hasMany(Purchase::class);
    }

    /**
     * Only this organization's suppliers. Always call it explicitly.
     *
     * @param  Builder<Supplier>  $query
     * @return Builder<Supplier>
     */
    public function scopeForOrganization(Builder $query, Organization|int $organization): Builder
    {
        return $query->where('organization_id', $organization instanceof Organization ? $organization->getKey() : $organization);
    }

    /**
     * Is there already a supplier with this name in the organization (inactive ones included)? The database
     * collation decides what "the same" means (case and accents ignored), so the Add form, the CSV import and the
     * re-check under the lock all give the same answer. Pass the id of the supplier being edited so it does not
     * count as its own duplicate.
     */
    public static function duplicateExists(int $organizationId, string $name, ?int $ignoreId = null): bool
    {
        return self::forOrganization($organizationId)
            ->where('name', $name)
            ->when($ignoreId, fn (Builder $query, int $id) => $query->whereKeyNot($id))
            ->exists();
    }

    /**
     * The one place a supplier is created, for the Add form and for the CSV import, so both set the owner and the
     * status the same way. Values must already be validated.
     *
     * @param  array{name: string, contact_person: ?string, phone: ?string, email: ?string, address: ?string, notes: ?string}  $values
     */
    public static function addTo(int $organizationId, array $values, RecordStatus $status): self
    {
        $supplier = new self($values);
        $supplier->organization_id = $organizationId;
        $supplier->status = $status;
        $supplier->save();

        return $supplier;
    }
}
