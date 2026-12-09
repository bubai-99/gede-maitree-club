<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The club logo (components/seal.blade.php) on the pages, and its files. */
class ClubLogoTest extends TestCase
{
    use RefreshDatabase;

    public function test_pages_show_the_logo_and_its_icon(): void
    {
        $this->get('/app/login')->assertOk()
            ->assertSee('class="club-logo', false)
            ->assertSee(asset('images/logo/logo-128.webp'), false)
            ->assertSee('alt="Gede Maitree Club logo"', false)
            ->assertSee('<link rel="icon" href="'.asset('favicon.png?v=3').'"', false);
    }

    public function test_the_logo_files_are_there(): void
    {
        foreach (['images/logo/logo-64.webp', 'images/logo/logo-128.webp', 'images/logo/logo-256.webp', 'images/logo/logo-512.webp', 'images/logo/logo-512.png', 'favicon.png', 'favicon.ico', 'og-image.png'] as $file) {
            $this->assertFileExists(public_path($file));
        }
        foreach (['member', 'admin'] as $app) {
            foreach (['180', '192', '512', 'maskable-192', 'maskable-512'] as $size) {
                $this->assertFileExists(public_path("icons/$app-$size.png"));
            }
        }
    }
}
