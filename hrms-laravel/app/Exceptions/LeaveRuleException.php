<?php

namespace App\Exceptions;

use RuntimeException;

// Replaces: AdjustmentException and HolidayException of the Java services. The message is shown to the user.
class LeaveRuleException extends RuntimeException
{
}
