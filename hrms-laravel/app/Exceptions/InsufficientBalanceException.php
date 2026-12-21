<?php

namespace App\Exceptions;

// Replaces: LeaveBalanceService.InsufficientBalanceException. The message is shown to the user.
class InsufficientBalanceException extends LeaveRuleException
{
}
