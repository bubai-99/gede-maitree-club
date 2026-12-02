<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Console → Email: which email setup is in use, and a test email (Admin only).
 */
class MailCheckTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->admin = User::factory()->committee()->create(['email' => 'secretary@example.org']);
        $this->admin->assignRole(Role::Admin->value);
    }

    public function test_the_admin_sees_the_setup_without_the_password(): void
    {
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => 'smtp.gmail.com', 'mail.mailers.smtp.port' => 587,
            'mail.mailers.smtp.username' => 'club@example.org', 'mail.mailers.smtp.password' => 'very-secret-app-pass']);

        $this->actingAs($this->admin)->get('/admin/email')->assertOk()
            ->assertSee('Sending real email')->assertSee('smtp.gmail.com')->assertSee('secretary@example.org')
            ->assertDontSee('very-secret-app-pass');
    }

    public function test_the_log_mailer_is_shown_as_not_sending(): void
    {
        config(['mail.default' => 'log']);

        $this->actingAs($this->admin)->get('/admin/email')->assertOk()->assertSee('Not sending');
    }

    public function test_a_test_email_is_sent(): void
    {
        Mail::fake();

        $this->actingAs($this->admin)->post('/admin/email', ['to' => 'secretary@example.org'])->assertSessionHas('status');
        $this->assertDatabaseHas('activity_log', ['log_name' => 'settings', 'event' => 'mail_test']);
    }

    public function test_a_failure_says_why(): void
    {
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1, 'mail.mailers.smtp.timeout' => 2]);

        $this->actingAs($this->admin)->post('/admin/email', ['to' => 'secretary@example.org'])->assertSessionHas('error');
    }

    public function test_only_the_admin(): void
    {
        $treasurer = User::factory()->committee()->create();
        $treasurer->assignRole(Role::Treasurer->value);

        $this->actingAs($treasurer)->get('/admin/email')->assertForbidden();
        $this->actingAs($treasurer)->post('/admin/email', ['to' => 'x@example.org'])->assertForbidden();
    }

    public function test_the_command_sends_a_test(): void
    {
        Mail::fake();

        $this->artisan('mail:test', ['to' => 'secretary@example.org'])->assertSuccessful();
    }
}
