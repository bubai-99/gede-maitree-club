<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

class PushKeysWriteTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = sys_get_temp_dir().'/push-keys-'.uniqid();
        File::ensureDirectoryExists($this->dir);
        $this->app->useEnvironmentPath($this->dir);
        $this->app->loadEnvironmentFrom('.env');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);

        parent::tearDown();
    }

    private function env(): string
    {
        return (string) file_get_contents($this->dir.'/.env');
    }

    public function test_it_fills_empty_keys_and_keeps_everything_else(): void
    {
        file_put_contents($this->dir.'/.env', "APP_NAME=Club\nVAPID_PUBLIC_KEY=\nVAPID_PRIVATE_KEY=\nVAPID_SUBJECT=\"mailto:a@example.org\"\n");

        $this->artisan('push:keys', ['--write' => true])->assertSuccessful();

        $env = $this->env();
        $this->assertMatchesRegularExpression('/^VAPID_PUBLIC_KEY=[A-Za-z0-9_-]{40,}$/m', $env);
        $this->assertMatchesRegularExpression('/^VAPID_PRIVATE_KEY=[A-Za-z0-9_-]{20,}$/m', $env);
        $this->assertStringContainsString("APP_NAME=Club\n", $env);
        $this->assertStringContainsString('VAPID_SUBJECT="mailto:a@example.org"', $env);
        $this->assertSame(1, substr_count($env, 'VAPID_PUBLIC_KEY='));
    }

    public function test_it_adds_the_lines_when_they_are_missing(): void
    {
        file_put_contents($this->dir.'/.env', 'APP_NAME=Club');

        $this->artisan('push:keys', ['--write' => true])->assertSuccessful();

        $this->assertMatchesRegularExpression('/^APP_NAME=Club\nVAPID_PUBLIC_KEY=\S+\nVAPID_PRIVATE_KEY=\S+\n$/', $this->env());
    }

    public function test_existing_keys_are_never_replaced(): void
    {
        $before = "VAPID_PUBLIC_KEY=keep-public\nVAPID_PRIVATE_KEY=keep-private\n";
        file_put_contents($this->dir.'/.env', $before);

        $this->artisan('push:keys', ['--write' => true])->assertSuccessful();

        $this->assertSame($before, $this->env());
    }
}
