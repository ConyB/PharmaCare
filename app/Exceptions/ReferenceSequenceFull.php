<?php

namespace App\Exceptions;

use RuntimeException;

/** A year's six-digit sequence for one organization and reference type is used up (999999). */
class ReferenceSequenceFull extends RuntimeException {}
