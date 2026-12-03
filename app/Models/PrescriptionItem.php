<?php

namespace App\Models;

use Database\Factories\PrescriptionItemFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * One prescribed medicine (DATABASE_DESIGN.md section 23, L14 plan D23). Organization and branch come through the
 * prescription. Nothing is mass assignable and an item is never changed or deleted through Eloquent: an edit of an open
 * prescription replaces all of its items in PrescriptionService (a query-builder delete, then new rows), so every edit
 * gives the items new ids, which is what the edit and dispensing stale checks compare.
 */
class PrescriptionItem extends Model
{
    /** @use HasFactory<PrescriptionItemFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('A prescription item is never changed; an edit replaces the items.'));
        static::deleting(fn (): never => throw new LogicException('A prescription item is deleted only by PrescriptionService when an edit replaces the items.'));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Prescription, $this>
     */
    public function prescription(): BelongsTo
    {
        return $this->belongsTo(Prescription::class);
    }

    /**
     * @return BelongsTo<Medicine, $this>
     */
    public function medicine(): BelongsTo
    {
        return $this->belongsTo(Medicine::class);
    }
}
