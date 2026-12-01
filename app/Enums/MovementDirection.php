<?php

namespace App\Enums;

/**
 * The direction of a stock movement (DATABASE_DESIGN.md section 20): the whole domain of the column. L10 writes only In.
 */
enum MovementDirection: string
{
    case In = 'IN';
    case Out = 'OUT';
}
