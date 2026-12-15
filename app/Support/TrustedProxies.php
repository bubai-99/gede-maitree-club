<?php

namespace App\Support;

use Illuminate\Http\Middleware\TrustProxies;

/**
 * Turns the TRUSTED_PROXIES setting (config/proxies.php) into the list of proxy addresses
 * whose forwarded headers Laravel believes.
 */
final class TrustedProxies
{
    /**
     * @return list<string>
     */
    public static function resolve(?string $setting): array
    {
        $setting = trim((string) $setting);

        if ($setting === '') {
            return [];
        }

        if (strtolower($setting) === 'cloudflare') {
            /** @var list<string> $ranges */
            $ranges = config('proxies.cloudflare', []);

            return $ranges;
        }

        // Never "*": trusting every address would let anyone fake their IP with a header.
        return array_values(array_filter(
            array_map('trim', explode(',', $setting)),
            fn (string $proxy): bool => $proxy !== '' && $proxy !== '*' && $proxy !== '**',
        ));
    }

    public static function apply(): void
    {
        $proxies = self::resolve(config('proxies.trusted'));

        if ($proxies !== []) {
            TrustProxies::at($proxies);
        }
    }
}
