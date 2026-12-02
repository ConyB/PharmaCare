<?php

namespace App\Models;

use Database\Factories\SaleItemFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * One medicine of a sale (DATABASE_DESIGN.md section 25). unit_price is the selling price SNAPSHOT taken at checkout;
 * a later price change never touches it. The batches it took are its allocations (sale_item_batches). Organization and
 * branch come through the sale. Nothing is mass assignable; an item is never edited or deleted.
 */
class SaleItem extends Model
{
    /** @use HasFactory<SaleItemFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('A sale item is never changed.'));
        static::deleting(fn (): never => throw new LogicException('A sale item is never deleted.'));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'unit_price' => 'decimal:2',
            'line_total' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<Sale, $this>
     */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    /**
     * @return BelongsTo<Medicine, $this>
     */
    public function medicine(): BelongsTo
    {
        return $this->belongsTo(Medicine::class);
    }

    /**
     * The batches this line took, in the order FEFO took them.
     *
     * @return HasMany<SaleItemBatch, $this>
     */
    public function allocations(): HasMany
    {
        return $this->hasMany(SaleItemBatch::class)->orderBy('id');
    }
}
