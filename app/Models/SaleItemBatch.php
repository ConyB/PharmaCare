<?php

namespace App\Models;

use Database\Factories\SaleItemBatchFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * One batch allocation of a sale item (DATABASE_DESIGN.md section 26): how many units FEFO took from which batch. The
 * allocations of an item add up to its quantity. Nothing is mass assignable; an allocation is never edited or deleted.
 */
class SaleItemBatch extends Model
{
    /** @use HasFactory<SaleItemBatchFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('A sale allocation is never changed.'));
        static::deleting(fn (): never => throw new LogicException('A sale allocation is never deleted.'));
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
     * @return BelongsTo<SaleItem, $this>
     */
    public function saleItem(): BelongsTo
    {
        return $this->belongsTo(SaleItem::class);
    }

    /**
     * @return BelongsTo<MedicineBatch, $this>
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(MedicineBatch::class, 'medicine_batch_id');
    }
}
