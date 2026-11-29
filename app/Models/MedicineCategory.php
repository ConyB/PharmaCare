<?php

namespace App\Models;

use App\Enums\RecordStatus;
use Database\Factories\MedicineCategoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A medicine category. `organization_id` and `status` are not fillable: the server sets them.
 * Categories are deactivated, never deleted (medicines refer to them; deactivating a category leaves its medicines unchanged).
 */
#[Fillable(['name', 'description'])]
class MedicineCategory extends Model
{
    /** @use HasFactory<MedicineCategoryFactory> */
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
     * Every medicine of the category, whatever its status (counts and the Details preview use all of them).
     *
     * @return HasMany<Medicine, $this>
     */
    public function medicines(): HasMany
    {
        return $this->hasMany(Medicine::class);
    }

    /**
     * Only this organization's categories. Always call it explicitly.
     *
     * @param  Builder<MedicineCategory>  $query
     * @return Builder<MedicineCategory>
     */
    public function scopeForOrganization(Builder $query, Organization|int $organization): Builder
    {
        return $query->where('organization_id', $organization instanceof Organization ? $organization->getKey() : $organization);
    }

    /**
     * The one place a category is created, for the Add form and for the CSV import, so both
     * set the owner and the status the same way. Values must already be validated.
     */
    public static function addTo(int $organizationId, string $name, ?string $description, RecordStatus $status): self
    {
        $category = new self(['name' => $name, 'description' => $description]);
        $category->organization_id = $organizationId;
        $category->status = $status;
        $category->save();

        return $category;
    }
}
