<?php

namespace App\Services;

// Replaces: LeaveBalanceService.Balance. One user's balance for one leave type and year.
class Balance
{
    public readonly float $carried;
    public readonly float $adjusted;
    public readonly bool $corrected;

    /** @param array{fixed: ?float, delta: float} $adjustments */
    public function __construct(
        public readonly string $type,
        public readonly float $allocated,
        public readonly float $used,
        array $adjustments,
        public readonly bool $exists = true,
    ) {
        $this->corrected = $adjustments['fixed'] !== null;
        $this->adjusted = $this->corrected ? 0.0 : $adjustments['delta'];
        $this->carried = $type !== 'AL' || $this->corrected ? 0.0 : min(
            LeaveBalanceService::MAX_CARRY_FORWARD_DAYS,
            max(0.0, round($allocated - LeaveBalanceService::ALLOCATIONS['AL'] - $adjustments['delta'], 1)),
        );
    }

    /** Can be negative when approved leave already exceeds the entitlement. */
    public function remaining(): float
    {
        return round($this->allocated - $this->used, 1);
    }

    /** How an annual leave allocation is made up, e.g. "18 + 1 carried + 2 adjusted". */
    public function breakdown(): string
    {
        if ($this->corrected) {
            return 'Set by administrator';
        }
        $text = self::days($this->allocated - $this->carried - $this->adjusted).' + '.self::days($this->carried).' carried';

        return $text.match (true) {
            $this->adjusted > 0 => ' + '.self::days($this->adjusted).' adjusted',
            $this->adjusted < 0 => ' - '.self::days(-$this->adjusted).' adjusted',
            default => '',
        };
    }

    /** Days as "3" or "2.5", never "3.0". */
    public static function days(float $value): string
    {
        return (string) (round($value, 1) + 0);
    }
}
