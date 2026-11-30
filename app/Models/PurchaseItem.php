<?php

namespace App\Models;

use Database\Factories\PurchaseItemFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One medicine line of a purchase. Nothing is mass assignable: PurchaseService builds each line with line() so the
 * quantity, the cost snapshot and the line total are always the ones it calculated. `unit_cost` and `line_total` are
 * snapshots and never change when the catalog does. The receiving columns stay empty until L10.
 */
class PurchaseItem extends Model
{
    /** @use HasFactory<PurchaseItemFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity_ordered' => 'integer',
            'quantity_received' => 'integer',
            'unit_cost' => 'decimal:2',
            'line_total' => 'decimal:2',
            'manufacture_date' => 'date',
            'expiry_date' => 'date',
        ];
    }

    /**
     * @return BelongsTo<Purchase, $this>
     */
    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }

    /**
     * @return BelongsTo<Medicine, $this>
     */
    public function medicine(): BelongsTo
    {
        return $this->belongsTo(Medicine::class);
    }

    /**
     * An unsaved line with the calculated values. Money is a "25000.50" text.
     */
    public static function line(int $medicineId, int $quantity, string $unitCost, string $lineTotal): self
    {
        $item = new self;
        $item->medicine_id = $medicineId;
        $item->quantity_ordered = $quantity;
        $item->quantity_received = 0;
        $item->unit_cost = $unitCost;
        $item->line_total = $lineTotal;

        return $item;
    }
}
