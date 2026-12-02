<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Messages after a form is sent show as toasts (components/flash.blade.php). */
class FlashToastTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_success_shows_as_a_toast_that_hides_itself(): void
    {
        $this->withSession(['status' => 'You have signed out.'])->get('/app/login')
            ->assertOk()
            ->assertSee('class="toast-stack', false)
            ->assertSee('class="toast toast-success" role="status"', false)
            ->assertSee('setTimeout(() => this.hide(), 6000)', false)
            ->assertSee('toast-timer', false)
            ->assertSee('You have signed out.');
    }

    public function test_an_error_shows_as_a_toast_that_stays_until_closed(): void
    {
        $html = $this->withSession(['error' => 'That did not work.'])->get('/')
            ->assertOk()
            ->assertSee('class="toast toast-error" role="alert"', false)
            ->assertSee('aria-label="Close"', false)
            ->assertSee('That did not work.')
            ->getContent();

        $error = substr($html, strpos($html, 'toast toast-error'), 1200);
        $this->assertStringNotContainsString('this.hide(), 6000', $error);
        $this->assertStringNotContainsString('toast-timer', $error);
    }

    public function test_no_toast_without_a_message(): void
    {
        $this->get('/')->assertOk()->assertDontSee('toast-stack', false);
    }
}
