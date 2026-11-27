<?php

namespace App\Models;

use App\Enums\RecordStatus;
use App\Enums\RoleCode;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use InvalidArgumentException;

/**
 * An application user. `organization_id`, `branch_id`, `role_id` and `status`
 * are not fillable: the server sets them explicitly, never a request.
 */
#[Fillable(['name', 'email', 'phone', 'username', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'status' => RecordStatus::class,
            'last_login_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (User $user): void {
            if ($user->branch_id === null) {
                return;
            }

            $branchBelongs = Branch::query()
                ->whereKey($user->branch_id)
                ->where('organization_id', $user->organization_id)
                ->exists();

            if (! $branchBelongs) {
                throw new InvalidArgumentException("A user's branch must belong to the user's organization.");
            }
        });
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
     * @return BelongsTo<Role, $this>
     */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /**
     * Only this organization's users. Always call it explicitly.
     *
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public function scopeForOrganization(Builder $query, Organization|int $organization): Builder
    {
        return $query->where('organization_id', $organization instanceof Organization ? $organization->getKey() : $organization);
    }

    public function roleCode(): RoleCode
    {
        return $this->role->code;
    }

    public function hasRole(RoleCode ...$codes): bool
    {
        return in_array($this->role->code, $codes, true);
    }

    public function isAdministrator(): bool
    {
        return $this->hasRole(RoleCode::Admin);
    }

    public function isActive(): bool
    {
        return $this->status === RecordStatus::Active;
    }

    /**
     * Can this user work at all? The user, the role and the organization must be
     * active, and a Pharmacist or Cashier also needs an active assigned branch.
     * An Administrator is never blocked by their branch: they fall back to the main branch.
     */
    public function canUseTheSystem(): bool
    {
        if (! $this->isActive() || ! $this->role->is_active || $this->organization->status !== RecordStatus::Active) {
            return false;
        }

        if ($this->isAdministrator()) {
            return true;
        }

        return $this->branch !== null && $this->branch->status === RecordStatus::Active;
    }

    public function initials(): string
    {
        return collect(preg_split('/\s+/', trim($this->name)))
            ->filter()
            ->take(2)
            ->map(fn (string $part): string => mb_strtoupper(mb_substr($part, 0, 1)))
            ->implode('');
    }
}
