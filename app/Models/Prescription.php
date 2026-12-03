<?php

namespace App\Models;

use App\Enums\PrescriptionStatus;
use App\Enums\SaleStatus;
use Database\Factories\PrescriptionFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

/**
 * A prescription (DATABASE_DESIGN.md section 22, L14 plan D23). It belongs to ONE branch for its whole life. Recording or
 * editing it never touches stock; a Completed sale made by SaleCheckoutService dispenses it.
 *
 * Nothing is mass assignable. Organization, branch, creator and reference are fixed at creation. The header fields
 * (customer, prescriber, date, notes) change only while the prescription is Pending or Processing. The status changes
 * ONLY through the four named methods below, each one a single approved transition called by one service (a test scans
 * app/ for the callers). A prescription is never deleted.
 */
class Prescription extends Model
{
    /** @use HasFactory<PrescriptionFactory> */
    use HasFactory;

    /** Never changed after creation. */
    private const FIXED_COLUMNS = ['organization_id', 'branch_id', 'created_by', 'prescription_reference'];

    /** Set only for the duration of one named status change. */
    private bool $statusChangeApproved = false;

    protected static function booted(): void
    {
        static::updating(function (Prescription $prescription): void {
            $prescription->guardUpdate();
        });
        static::deleting(fn (): never => throw new LogicException('A prescription is never deleted.'));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => PrescriptionStatus::class,
            'prescription_date' => 'date',
        ];
    }

    /** Pending to Processing. Called only by PrescriptionService::process(), on the row it locked. */
    public function markProcessing(): void
    {
        $this->changeStatus([PrescriptionStatus::Pending], PrescriptionStatus::Processing);
    }

    /** Pending or Processing to Cancelled, for good. Called only by PrescriptionService::cancel(), on the row it locked. */
    public function cancelBeforeDispensing(): void
    {
        $this->changeStatus([PrescriptionStatus::Pending, PrescriptionStatus::Processing], PrescriptionStatus::Cancelled);
    }

    /** Pending or Processing to Dispensed. Called only by SaleCheckoutService, in the dispensing sale's transaction. */
    public function markDispensed(): void
    {
        $this->changeStatus([PrescriptionStatus::Pending, PrescriptionStatus::Processing], PrescriptionStatus::Dispensed);
    }

    /** Dispensed back to Pending. Called only by SaleCancellationService, when it cancels the dispensing sale. */
    public function returnToPending(): void
    {
        $this->changeStatus([PrescriptionStatus::Dispensed], PrescriptionStatus::Pending);
    }

    /**
     * @param  list<PrescriptionStatus>  $from
     *
     * @throws LogicException when the prescription is not in one of the $from states, or anything else is changed
     */
    private function changeStatus(array $from, PrescriptionStatus $to): void
    {
        if (! in_array($this->status, $from, true) || array_diff(array_keys($this->getDirty()), ['updated_at']) !== []) {
            throw new LogicException("A {$this->status?->value} prescription cannot become {$to->value}.");
        }

        $this->status = $to;
        $this->statusChangeApproved = true;

        try {
            $this->save();
        } finally {
            $this->statusChangeApproved = false;
        }
    }

    /** What the updating guard lets through: one named status change, or a header edit of an open prescription. */
    private function guardUpdate(): void
    {
        if (array_intersect(array_keys($this->getDirty()), self::FIXED_COLUMNS) !== []) {
            throw new LogicException('The organization, branch, creator and reference of a prescription never change.');
        }

        if ($this->statusChangeApproved) {
            return;
        }

        if ($this->isDirty('status')) {
            throw new LogicException('A prescription status changes only through its named methods.');
        }

        $original = PrescriptionStatus::tryFrom((string) ($this->getRawOriginal('status') ?? ''));

        if ($original === null || ! $original->isOpen()) {
            throw new LogicException('A dispensed or cancelled prescription is a historical record and is never edited.');
        }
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
     * NULL for a walk-in / unlinked prescription.
     *
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * The user who recorded the prescription.
     *
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<PrescriptionItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(PrescriptionItem::class)->orderBy('id');
    }

    /**
     * Every sale that dispensed this prescription, cancelled ones included, oldest first.
     *
     * @return HasMany<Sale, $this>
     */
    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class)->orderBy('id');
    }

    /**
     * The one Completed dispensing sale, if there is one (there is never more than one: SaleCheckoutService checks it
     * under the prescription row lock).
     *
     * @return HasOne<Sale, $this>
     */
    public function completedSale(): HasOne
    {
        return $this->hasOne(Sale::class)->where('status', SaleStatus::Completed->value);
    }

    /**
     * Only this organization's prescriptions. Always call it explicitly.
     *
     * @param  Builder<Prescription>  $query
     * @return Builder<Prescription>
     */
    public function scopeForOrganization(Builder $query, Organization|int $organization): Builder
    {
        return $query->where('organization_id', $organization instanceof Organization ? $organization->getKey() : $organization);
    }

    /**
     * Only this branch's prescriptions (prescriptions are branch-owned). Use it together with forOrganization().
     *
     * @param  Builder<Prescription>  $query
     * @return Builder<Prescription>
     */
    public function scopeInBranch(Builder $query, Branch|int $branch): Builder
    {
        return $query->where('branch_id', $branch instanceof Branch ? $branch->getKey() : $branch);
    }

    /** Pending or Processing: editable, cancellable and dispensable (the frozen editable()). */
    public function isOpen(): bool
    {
        return $this->status->isOpen();
    }

    /** "Walk-in / unlinked" when the prescription has no customer (the frozen wording). */
    public function customerName(): string
    {
        return $this->customer?->name ?? 'Walk-in / unlinked';
    }
}
