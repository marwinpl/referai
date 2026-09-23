<?php

namespace App\Services\Gemini;

use Illuminate\Support\Facades\RateLimiter;

/**
 * Two independent Gemini call caps, checked only inside AnalyzeClip right
 * before it actually calls Gemini — never at upload time. Uses the
 * RateLimiter facade directly (not RateLimiter::for(), which is
 * route-middleware oriented) since these limits are enforced from a queued
 * job, not an HTTP request.
 */
class GeminiRateLimiter
{
    private const DAILY_KEY = 'gemini:daily';

    private const HOURLY_DECAY_SECONDS = 3600;

    private const DAILY_DECAY_SECONDS = 86400;

    public function tooManyForUser(int $userId): bool
    {
        return RateLimiter::tooManyAttempts(
            $this->userKey($userId),
            (int) config('services.gemini.hourly_cap_per_user'),
        );
    }

    public function tooManyGlobally(): bool
    {
        return RateLimiter::tooManyAttempts(
            self::DAILY_KEY,
            (int) config('services.gemini.daily_cap'),
        );
    }

    /**
     * Record that a Gemini call is actually starting — hits both the
     * per-user and the global counter.
     */
    public function hit(int $userId): void
    {
        RateLimiter::hit($this->userKey($userId), self::HOURLY_DECAY_SECONDS);
        RateLimiter::hit(self::DAILY_KEY, self::DAILY_DECAY_SECONDS);
    }

    private function userKey(int $userId): string
    {
        return "gemini:user:{$userId}";
    }
}
