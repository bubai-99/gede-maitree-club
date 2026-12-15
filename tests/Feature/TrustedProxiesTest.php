<?php

namespace Tests\Feature;

use App\Support\TrustedProxies;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class TrustedProxiesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Route::get('/_test/ip', fn (Request $request) => $request->ip().' '.($request->isSecure() ? 'https' : 'http'));
    }

    protected function tearDown(): void
    {
        TrustProxies::flushState();

        parent::tearDown();
    }

    private function trust(string $setting): void
    {
        TrustProxies::flushState();
        config(['proxies.trusted' => $setting]);
        TrustedProxies::apply();
    }

    private function ipFrom(string $remote, string $forwardedFor): string
    {
        return (string) $this->call('GET', '/_test/ip', server: [
            'REMOTE_ADDR' => $remote,
            'HTTP_X_FORWARDED_FOR' => $forwardedFor,
            'HTTP_X_FORWARDED_PROTO' => 'https',
        ])->getContent();
    }

    public function test_without_a_proxy_the_forwarded_header_is_ignored(): void
    {
        $this->trust('');

        $this->assertSame('203.0.113.50 http', $this->ipFrom('203.0.113.50', '198.51.100.7'));
    }

    public function test_behind_cloudflare_each_visitor_keeps_their_own_address(): void
    {
        $this->trust('cloudflare');

        $this->assertSame('198.51.100.7 https', $this->ipFrom('162.158.10.20', '198.51.100.7'));
        $this->assertSame('198.51.100.8 https', $this->ipFrom('172.68.1.1', '198.51.100.8'));
    }

    public function test_a_forwarded_header_from_outside_cloudflare_cannot_fake_an_address(): void
    {
        $this->trust('cloudflare');

        $this->assertSame('203.0.113.50 http', $this->ipFrom('203.0.113.50', '198.51.100.7'));
    }

    public function test_a_list_of_proxies_is_read_and_a_wildcard_is_never_trusted(): void
    {
        $this->assertSame(['10.0.0.1', '10.1.0.0/16'], TrustedProxies::resolve(' 10.0.0.1, 10.1.0.0/16 ,'));
        $this->assertSame([], TrustedProxies::resolve('*'));
        $this->assertSame([], TrustedProxies::resolve(null));
        $this->assertContains('162.158.0.0/15', TrustedProxies::resolve('Cloudflare'));
    }
}
