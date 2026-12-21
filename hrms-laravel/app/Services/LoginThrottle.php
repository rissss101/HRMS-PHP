<?php

namespace App\Services;

use Illuminate\Support\Facades\RateLimiter;

// New security measure (no Java equivalent): 5 wrong tries block the pair for one minute.
class LoginThrottle
{
    private const MAX_ATTEMPTS = 5;

    private const DECAY_SECONDS = 60;

    /** Returns the message to show while blocked, or null if the attempt may go ahead. */
    public function blockedMessage(string $action, ?string $identifier): ?string
    {
        $key = $this->key($action, $identifier);

        if (! RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            return null;
        }

        return 'Too many attempts. Please try again in '.RateLimiter::availableIn($key).' seconds.';
    }

    public function failed(string $action, ?string $identifier): void
    {
        RateLimiter::hit($this->key($action, $identifier), self::DECAY_SECONDS);
    }

    public function clear(string $action, ?string $identifier): void
    {
        RateLimiter::clear($this->key($action, $identifier));
    }

    private function key(string $action, ?string $identifier): string
    {
        return $action.'|'.mb_strtolower((string) $identifier).'|'.request()->ip();
    }
}
