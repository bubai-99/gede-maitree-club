<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Family;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AdminCreateCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_it_makes_the_first_admin_with_a_typed_password(): void
    {
        $this->artisan('admin:create', ['email' => 'Secretary@Example.org', '--name' => 'Club Secretary', '--phone' => '+91 98300 12345'])
            ->expectsQuestion('Password (at least 8 characters)', 'a-long-password')
            ->expectsQuestion('The same password again', 'a-long-password')
            ->assertSuccessful();

        $admin = User::query()->where('email', 'secretary@example.org')->firstOrFail();

        $this->assertTrue($admin->isAdmin());
        $this->assertTrue($admin->isCommitteeMember());
        $this->assertSame('9830012345', $admin->phone);
        $this->assertTrue(Hash::check('a-long-password', $admin->password));
        $this->assertNotNull($admin->email_verified_at);
    }

    public function test_the_admin_can_sign_in_to_the_console(): void
    {
        $this->artisan('admin:create', ['email' => 'secretary@example.org', '--name' => 'Club Secretary'])
            ->expectsQuestion('Password (at least 8 characters)', 'a-long-password')
            ->expectsQuestion('The same password again', 'a-long-password')
            ->assertSuccessful();

        $this->post('/admin/login', ['login' => 'secretary@example.org', 'password' => 'a-long-password'])
            ->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticated();
    }

    public function test_a_short_or_mistyped_password_is_refused(): void
    {
        $this->artisan('admin:create', ['email' => 'secretary@example.org', '--name' => 'Club Secretary'])
            ->expectsQuestion('Password (at least 8 characters)', 'short')
            ->assertFailed();

        $this->artisan('admin:create', ['email' => 'secretary@example.org', '--name' => 'Club Secretary'])
            ->expectsQuestion('Password (at least 8 characters)', 'a-long-password')
            ->expectsQuestion('The same password again', 'another-password')
            ->assertFailed();

        $this->assertDatabaseMissing('users', ['email' => 'secretary@example.org']);
    }

    public function test_without_a_terminal_it_emails_a_link_to_set_the_password(): void
    {
        Notification::fake();

        $this->artisan('admin:create', ['email' => 'secretary@example.org', '--name' => 'Club Secretary', '--reset-link' => true, '--no-interaction' => true])
            ->assertSuccessful();

        $admin = User::query()->where('email', 'secretary@example.org')->firstOrFail();
        $this->assertTrue($admin->isAdmin());
        Notification::assertSentTo($admin, ResetPassword::class);
    }

    public function test_without_a_terminal_or_a_reset_link_nothing_is_made(): void
    {
        $this->artisan('admin:create', ['email' => 'secretary@example.org', '--name' => 'Club Secretary', '--no-interaction' => true])
            ->assertFailed();

        $this->assertDatabaseMissing('users', ['email' => 'secretary@example.org']);
    }

    public function test_an_existing_member_becomes_an_admin_and_keeps_their_password(): void
    {
        $member = User::factory()->create(['email' => 'head@example.org', 'family_id' => Family::factory()->create()->id, 'password' => 'their-own-password']);
        $member->assignRole(Role::Member->value);

        $this->artisan('admin:create', ['email' => 'head@example.org'])->assertSuccessful();

        $member->refresh();
        $this->assertTrue($member->isAdmin());
        $this->assertTrue($member->isCommitteeMember());
        $this->assertTrue($member->isMember());
        $this->assertTrue(Hash::check('their-own-password', $member->password));
    }

    public function test_bad_input_is_refused(): void
    {
        $this->artisan('admin:create', ['email' => 'not-an-email', '--name' => 'X'])->assertFailed();
        $this->artisan('admin:create', ['email' => 'a@example.org', '--name' => 'X', '--phone' => '12345'])->assertFailed();

        User::factory()->create(['phone' => '9830012345']);
        $this->artisan('admin:create', ['email' => 'a@example.org', '--name' => 'X', '--phone' => '9830012345', '--reset-link' => true])->assertFailed();

        $this->assertDatabaseMissing('users', ['email' => 'a@example.org']);
    }

    public function test_it_asks_for_the_roles_to_be_set_up_first(): void
    {
        \Spatie\Permission\Models\Role::query()->delete();

        $this->artisan('admin:create', ['email' => 'secretary@example.org', '--name' => 'Club Secretary', '--reset-link' => true])
            ->expectsOutputToContain('RoleSeeder')
            ->assertFailed();
    }
}
