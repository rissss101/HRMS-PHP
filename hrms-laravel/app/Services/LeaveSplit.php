<?php

namespace App\Services;

// Replaces: EmergencyLeaveSplit.Split. What an emergency leave request was turned into; elId 0 = all of it is unpaid.
class LeaveSplit
{
    public function __construct(
        public readonly int $elId,
        public readonly int $ulId,
        public readonly float $elDays,
        public readonly float $ulDays,
        public readonly string $ulStatus,
        public readonly string $ulStart,
        public readonly string $ulEnd,
    ) {}

    public function describe(): string
    {
        $ul = Balance::days($this->ulDays)." day(s) ({$this->ulStart}".($this->ulStart === $this->ulEnd ? '' : " to {$this->ulEnd}")
            .") recorded as Unpaid Leave #{$this->ulId}".($this->ulStatus === 'PENDING' ? ', awaiting approval' : '').'.';

        return $this->elId === 0 ? "No Emergency Leave left: $ul"
            : Balance::days($this->elDays)." day(s) kept as Emergency Leave #{$this->elId} and $ul";
    }
}
