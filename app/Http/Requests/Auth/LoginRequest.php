<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Sign-in with a mobile number or email and a password.
 *
 * Throttling, built so that a stranger cannot lock the real person out:
 * - 5 wrong tries a minute, and a 15-minute lockout after 10, for a login **from one address**;
 * - 30 wrong tries an hour from one address across all logins (someone trying many accounts);
 * - 50 wrong tries an hour for a login from anywhere locks it, **except on a device that has
 *   signed in to it before** (an encrypted "known device" cookie), so the owner's own phone
 *   still gets in while a spread-out attack is stopped.
 */
class LoginRequest extends FormRequest
{
    public const MAX_PER_MINUTE = 5;

    public const MAX_BEFORE_LOCKOUT = 10;

    public const LOCKOUT_SECONDS = 900;

    public const MAX_PER_ADDRESS_HOUR = 30;

    public const MAX_PER_LOGIN_HOUR = 50;

    public const DEVICE_COOKIE = 'gmc_known';

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'login' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
            'remember' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * Check the password and sign in. Returns the signed-in user.
     *
     * @throws ValidationException
     */
    public function authenticate(): User
    {
        $this->ensureIsNotRateLimited();

        $login = trim($this->string('login')->toString());
        $credentials = filter_var($login, FILTER_VALIDATE_EMAIL)
            ? ['email' => Str::lower($login)]
            : ['phone' => User::normalisePhone($login)];

        if (! Auth::attempt([...$credentials, 'password' => $this->string('password')->toString()], $this->boolean('remember'))) {
            RateLimiter::hit($this->throttleKey(), 60);
            RateLimiter::hit($this->lockoutKey(), self::LOCKOUT_SECONDS);
            RateLimiter::hit($this->addressKey(), 3600);
            RateLimiter::hit($this->accountKey(), 3600);

            throw ValidationException::withMessages([
                'login' => __('auth.failed'),
            ]);
        }

        RateLimiter::clear($this->throttleKey());
        RateLimiter::clear($this->lockoutKey());
        $this->rememberDevice();

        /** @var User $user */
        $user = Auth::user();

        return $user;
    }

    /**
     * @throws ValidationException
     */
    public function ensureIsNotRateLimited(): void
    {
        $limits = [
            [$this->throttleKey(), self::MAX_PER_MINUTE],
            [$this->lockoutKey(), self::MAX_BEFORE_LOCKOUT],
            [$this->addressKey(), self::MAX_PER_ADDRESS_HOUR],
        ];

        if (! $this->isKnownDevice()) {
            $limits[] = [$this->accountKey(), self::MAX_PER_LOGIN_HOUR];
        }

        foreach ($limits as [$key, $max]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                event(new Lockout($this));

                throw ValidationException::withMessages([
                    'login' => __('auth.throttle', ['seconds' => RateLimiter::availableIn($key)]),
                ]);
            }
        }
    }

    public function throttleKey(): string
    {
        return Str::transliterate($this->loginName().'|'.$this->ip());
    }

    public function lockoutKey(): string
    {
        return 'lockout|'.Str::transliterate($this->loginName()).'|'.$this->ip();
    }

    public function addressKey(): string
    {
        return 'login-address|'.$this->ip();
    }

    public function accountKey(): string
    {
        return 'login-account|'.hash('sha256', $this->loginName());
    }

    private function loginName(): string
    {
        return Str::lower(trim($this->string('login')->toString()));
    }

    /**
     * Logins this browser has signed in to (hashed; the cookie is encrypted by Laravel).
     *
     * @return list<string>
     */
    private function knownLogins(): array
    {
        $value = json_decode((string) $this->cookie(self::DEVICE_COOKIE, '[]'), true);

        return is_array($value) ? array_values(array_filter($value, 'is_string')) : [];
    }

    private function isKnownDevice(): bool
    {
        return in_array(hash('sha256', $this->loginName()), $this->knownLogins(), true);
    }

    private function rememberDevice(): void
    {
        $known = array_values(array_unique([hash('sha256', $this->loginName()), ...$this->knownLogins()]));

        Cookie::queue(self::DEVICE_COOKIE, (string) json_encode(array_slice($known, 0, 5)), 60 * 24 * 365, null, null, null, true, false, 'lax');
    }
}
