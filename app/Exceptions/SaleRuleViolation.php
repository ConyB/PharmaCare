<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A checkout rule refused the sale (for example "Only 3 saleable units of Paracetamol 500mg are currently available.").
 * Nothing was saved. The controller sends the cashier back to the Point of Sale with the cart refilled and the message
 * in the frozen #posError place.
 */
class SaleRuleViolation extends RuntimeException {}
