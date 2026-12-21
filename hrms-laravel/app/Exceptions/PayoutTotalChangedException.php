<?php

namespace App\Exceptions;

use RuntimeException;

/** The total the Finance page showed is not the total the database holds (B51). New rule, no Java file. */
class PayoutTotalChangedException extends RuntimeException
{
}
