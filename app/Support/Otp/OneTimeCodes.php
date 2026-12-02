<?php

namespace App\Support\Otp;

use App\Contracts\OtpSender;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Six-digit sign-in codes, stored hashed in the cache.
 *
 * - A code lives 10 minutes from when it was sent; wrong tries never extend it.
 * - Five tries per code, counted atomically before the code is checked, so parallel
 *   requests cannot each get a free guess.
 * - Ten wrong codes per phone per day across all codes: asking for a new code does not
 *   give a fresh budget.
 */
class OneTimeCodes
{
    public const TTL_SECONDS = 600;

    public const MAX_TRIES = 5;

    public const DAILY_FAILURES = 10;

    public function __construct(private readonly OtpSender $sender) {}

    /**
     * Sign-in by code is offered only with a real SMS driver in production: the "log" driver
     * writes codes to the log file, which must never be how a live site signs people in.
     */
    public static function available(): bool
    {
        return ! app()->isProduction() || config('services.otp.driver') !== 'log';
    }

    public function issue(string $phone): void
    {
        if ($this->lockedOut($phone)) {
            return;
        }

        $code = (string) random_int(100000, 999999);

        Cache::put($this->key($phone), ['hash' => Hash::make($code)], self::TTL_SECONDS);
        RateLimiter::clear($this->triesKey($phone));

        $this->sender->send($phone, $code);
    }

    public function verify(string $phone, string $code): bool
    {
        if ($this->lockedOut($phone)) {
            return false;
        }

        $key = $this->key($phone);
        $entry = Cache::get($key);

        if (! is_array($entry) || ! is_string($entry['hash'] ?? null)) {
            return false;
        }

        // Count the try before checking: an atomic increment, so N parallel guesses use N tries.
        if (RateLimiter::hit($this->triesKey($phone), self::TTL_SECONDS) > self::MAX_TRIES) {
            Cache::forget($key);

            return false;
        }

        if (! Hash::check($code, $entry['hash'])) {
            RateLimiter::hit($this->failuresKey($phone), 86400);

            return false;
        }

        Cache::forget($key);
        RateLimiter::clear($this->triesKey($phone));

        return true;
    }

    public function lockedOut(string $phone): bool
    {
        return RateLimiter::tooManyAttempts($this->failuresKey($phone), self::DAILY_FAILURES);
    }

    private function key(string $phone): string
    {
        return 'otp:'.hash('sha256', $phone);
    }

    private function triesKey(string $phone): string
    {
        return 'otp-tries:'.hash('sha256', $phone);
    }

    private function failuresKey(string $phone): string
    {
        return 'otp-failures:'.hash('sha256', $phone);
    }
}
