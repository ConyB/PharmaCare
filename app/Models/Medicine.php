<?php

namespace App\Models;

use App\Enums\RecordStatus;
use Database\Factories\MedicineFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A medicine of the organization's catalog, shared by all its branches. Medicine is not Batch: there is no stock,
 * batch, expiry or cost here. `organization_id`, `medicine_category_id` and `status` are not fillable: the server
 * sets them in addTo() / MedicineService. Medicines are deactivated, never deleted.
 */
#[Fillable(['name', 'generic_name', 'dosage_form', 'strength', 'unit', 'selling_price', 'reorder_level', 'description'])]
class Medicine extends Model
{
    /** @use HasFactory<MedicineFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => RecordStatus::class,
            // A string such as "25000.50": money is never a float.
            'selling_price' => 'decimal:2',
            'reorder_level' => 'integer',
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
     * @return BelongsTo<MedicineCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(MedicineCategory::class, 'medicine_category_id');
    }

    /**
     * Every batch of this medicine, in every branch. Scope it with MedicineBatch::forOrganization() / inBranch().
     *
     * @return HasMany<MedicineBatch, $this>
     */
    public function batches(): HasMany
    {
        return $this->hasMany(MedicineBatch::class);
    }

    /**
     * Only this organization's medicines. Always call it explicitly.
     *
     * @param  Builder<Medicine>  $query
     * @return Builder<Medicine>
     */
    public function scopeForOrganization(Builder $query, Organization|int $organization): Builder
    {
        return $query->where('organization_id', $organization instanceof Organization ? $organization->getKey() : $organization);
    }

    /**
     * Is there already a medicine with this name, strength and dosage form in the organization (inactive ones
     * included)? The database collation decides what "the same" means (case and accents ignored), so the Add
     * form, the CSV import and the re-check under the lock all give the same answer. Pass the id of the
     * medicine being edited so it does not count as its own duplicate.
     */
    public static function duplicateExists(int $organizationId, string $name, string $strength, string $dosageForm, ?int $ignoreId = null): bool
    {
        return self::forOrganization($organizationId)
            ->where('name', $name)
            ->where('strength', $strength)
            ->where('dosage_form', $dosageForm)
            ->when($ignoreId, fn (Builder $query, int $id) => $query->whereKeyNot($id))
            ->exists();
    }

    /**
     * The one place a medicine is created, for the Add form and for the CSV import, so both set the owner,
     * the category and the status the same way. Values must already be validated.
     *
     * @param  array{name: string, generic_name: ?string, dosage_form: string, strength: string, unit: string, selling_price: string, reorder_level: int|string, description: ?string}  $values
     */
    public static function addTo(int $organizationId, int $categoryId, array $values, RecordStatus $status): self
    {
        $medicine = new self($values);
        $medicine->organization_id = $organizationId;
        $medicine->medicine_category_id = $categoryId;
        $medicine->status = $status;
        $medicine->save();

        return $medicine;
    }
}
