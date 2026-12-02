<?php

namespace App\Enums;

/**
 * The fixed reasons of an Adjustment In or Adjustment Out (plan D18 item 4). "Opening Stock" is not here: it is the fixed
 * reason of the Record Opening Stock workflow and is never chosen in a form. The reason is stored at the start of
 * stock_movements.notes (see StockAdjustmentFieldRules::notesFor()); there is no reason column.
 */
enum StockAdjustmentReason: string
{
    case CountCorrection = 'Count Correction';
    case Other = 'Other';
}
