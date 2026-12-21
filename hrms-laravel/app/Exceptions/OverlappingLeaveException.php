<?php

namespace App\Exceptions;

use RuntimeException;

// New rule (2026-12-16), no Java equivalent: one staff member cannot hold two leave requests for the same date.
class OverlappingLeaveException extends RuntimeException {}
