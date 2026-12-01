<?php

namespace App\Models;

use App\Enums\RecordStatus;
use Database\Factories\BranchFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A physical pharmacy branch. `organization_id`, `status` and `is_main` are not
 * fillable: the server sets them explicitly.
 */
#[Fillable(['name', 'code', 'phone', 'email', 'address'])]
class Branch extends Model
{
    /** @use HasFactory<BranchFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => RecordStatus::class,
            'is_main' => 'boolean',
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
     * @return HasMany<User, $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * Locks EVERY branch row of the organization FOR UPDATE and returns them (call it inside a transaction). BranchService,
     * UserService and PurchaseService all start with this statement, so their transactions run one after another.
     *
     * The statement is forced through the (organization_id, code) unique index. Without the hint the optimizer sometimes
     * reads the primary key (id order) and sometimes that index (code order), and InnoDB takes row locks in the order it
     * reads them: two transactions reading in different orders deadlocked when they overlapped (found by
     * scripts/concurrency-check.php in L9). With the hint every transaction takes the same locks in the same order, and
     * only this organization's rows are locked (a primary key scan locks every organization's rows). The rows are LOCKED in
     * (organization_id, code) index order; `orderBy('id')` only orders the rows that are returned.
     *
     * @return Collection<int, Branch>
     */
    public static function lockAllOf(Organization|int $organization): Collection
    {
        return self::query()
            ->fromRaw('`branches` force index (branches_organization_id_code_unique)')
            ->forOrganization($organization)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
    }

    /**
     * Only this organization's branches. Always call it explicitly.
     *
     * @param  Builder<Branch>  $query
     * @return Builder<Branch>
     */
    public function scopeForOrganization(Builder $query, Organization|int $organization): Builder
    {
        return $query->where('organization_id', $organization instanceof Organization ? $organization->getKey() : $organization);
    }
}
