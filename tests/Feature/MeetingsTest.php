<?php

namespace Tests\Feature;

use App\Enums\MeetingKind;
use App\Enums\Role;
use App\Meetings\MinuteBook;
use App\Models\Meeting;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Meetings and minutes: schedule, write minutes after, publish (locked), reopen (logged);
 * members see the AGM and meetings opened to them.
 */
class MeetingsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->admin = User::factory()->committee()->create(['name' => 'Sample Secretary']);
        $this->admin->assignRole(Role::Admin->value);
    }

    private function member(): User
    {
        $user = User::factory()->forFamily()->create();
        $user->assignRole(Role::Member->value);

        return $user;
    }

    private function meeting(array $data = []): Meeting
    {
        return app(MinuteBook::class)->schedule([
            'kind' => MeetingKind::Committee,
            'title' => 'Sample committee meeting',
            'starts_at' => now()->addDays(3),
            'agenda' => "1. Budget\n2. Volunteers",
            ...$data,
        ], $this->admin);
    }

    public function test_the_secretary_schedules_a_meeting(): void
    {
        $this->actingAs($this->admin)->get('/admin/meetings/new')->assertOk();

        $this->actingAs($this->admin)->post('/admin/meetings', [
            'kind' => 'agm', 'title' => 'AGM 2026', 'starts_at' => now()->addWeek()->format('Y-m-d\TH:i'),
            'place' => 'Club room', 'agenda' => '1. Accounts',
        ])->assertRedirect();

        $meeting = Meeting::query()->sole();
        $this->assertTrue($meeting->open_to_members, 'The AGM is always open to members.');
        $this->assertSame($meeting->starts_at->toDateString(), $meeting->held_on->toDateString());
        $this->actingAs($this->admin)->get('/admin/meetings')->assertOk()->assertSee('AGM 2026');
        $this->actingAs($this->admin)->get("/admin/meetings/{$meeting->id}")->assertOk()->assertSee('Accounts');
    }

    public function test_minutes_only_after_the_meeting_then_publish_locks_them(): void
    {
        $meeting = $this->meeting(['open_to_members' => true]);
        $form = ['minutes' => 'Budget discussed.', 'decisions' => "Budget passed.\n\nVolunteers listed.", 'attendees' => [$this->admin->id], 'members_present' => 5];

        $this->actingAs($this->admin)->put("/admin/meetings/{$meeting->id}/minutes", $form)->assertSessionHas('error');

        $this->travel(4)->days();
        $this->actingAs($this->admin)->get("/admin/meetings/{$meeting->id}/minutes")->assertOk()->assertSee('Sample Secretary');
        $this->actingAs($this->admin)->put("/admin/meetings/{$meeting->id}/minutes", $form)->assertSessionHas('status');
        $meeting->refresh();
        $this->assertSame(['Budget passed.', 'Volunteers listed.'], $meeting->decisions);
        $this->assertSame([$this->admin->id], $meeting->attendees);

        // Draft minutes: members do not see the past meeting yet.
        $member = $this->member();
        $this->actingAs($member)->get("/app/meetings/{$meeting->id}")->assertNotFound();

        $this->actingAs($this->admin)->post("/admin/meetings/{$meeting->id}/publish")->assertSessionHas('status');
        $this->actingAs($member)->get('/app/meetings')->assertOk()->assertSee('Sample committee meeting');
        $this->actingAs($member)->get("/app/meetings/{$meeting->id}")->assertOk()->assertSee('Budget passed.')->assertSee('Budget discussed.');

        // Published minutes are locked…
        $this->actingAs($this->admin)->put("/admin/meetings/{$meeting->id}/minutes", [...$form, 'minutes' => 'Changed'])->assertSessionHas('error');
        $this->assertSame('Budget discussed.', $meeting->refresh()->minutes);

        // …until reopened with a reason, which is logged.
        $this->actingAs($this->admin)->post("/admin/meetings/{$meeting->id}/reopen", ['reason' => 'Typo in decision 2'])->assertRedirect();
        $this->assertNull($meeting->refresh()->minutes_published_at);
        $this->assertDatabaseHas('activity_log', ['log_name' => 'meetings', 'event' => 'reopened']);
        $this->actingAs($member)->get("/app/meetings/{$meeting->id}")->assertNotFound();
    }

    public function test_publishing_needs_minutes(): void
    {
        $meeting = $this->meeting(['starts_at' => now()->subHour()]);

        $this->actingAs($this->admin)->post("/admin/meetings/{$meeting->id}/publish")->assertSessionHas('error');
        $this->assertNull($meeting->refresh()->minutes_published_at);
    }

    public function test_members_see_only_meetings_open_to_them(): void
    {
        $closed = $this->meeting(['title' => 'Committee only']);
        $open = $this->meeting(['title' => 'Open meeting', 'open_to_members' => true]);
        $member = $this->member();

        $this->actingAs($member)->get('/app/meetings')->assertOk()->assertSee('Open meeting')->assertDontSee('Committee only');
        $this->actingAs($member)->get("/app/meetings/{$open->id}")->assertOk()->assertSee('Budget');
        $this->actingAs($member)->get("/app/meetings/{$closed->id}")->assertNotFound();
        $this->actingAs($member)->get('/app')->assertOk()->assertSee('Open meeting');
    }

    public function test_only_meetings_manage_writes_but_the_committee_reads(): void
    {
        $meeting = $this->meeting();
        $treasurer = User::factory()->committee()->create();
        $treasurer->assignRole(Role::Treasurer->value);

        $this->actingAs($treasurer)->get('/admin/meetings')->assertOk();
        $this->actingAs($treasurer)->get("/admin/meetings/{$meeting->id}")->assertOk();
        $this->actingAs($treasurer)->get('/admin/meetings/new')->assertForbidden();
        $this->actingAs($treasurer)->post("/admin/meetings/{$meeting->id}/cancel", ['reason' => 'No'])->assertForbidden();
        $this->actingAs($this->member())->get('/admin/meetings')->assertRedirect(route('admin.login'));
    }

    public function test_a_meeting_is_cancelled_with_a_reason_but_not_once_it_has_minutes(): void
    {
        $meeting = $this->meeting(['open_to_members' => true]);
        $this->actingAs($this->admin)->post("/admin/meetings/{$meeting->id}/cancel", ['reason' => 'Heavy rain warning'])->assertSessionHas('status');
        $this->assertNotNull($meeting->refresh()->cancelled_at);
        $this->actingAs($this->member())->get("/app/meetings/{$meeting->id}")->assertOk()->assertSee('Heavy rain warning');

        $held = $this->meeting(['starts_at' => now()->subDay()]);
        app(MinuteBook::class)->writeMinutes($held, ['minutes' => 'Held.', 'minutes_bn' => null, 'decisions' => [], 'decisions_bn' => [], 'attendees' => [], 'members_present' => null], $this->admin);
        $this->actingAs($this->admin)->post("/admin/meetings/{$held->id}/cancel", ['reason' => 'Oops'])->assertSessionHas('error');
        $this->assertNull($held->refresh()->cancelled_at);
    }

    public function test_a_poll_can_belong_to_a_meeting(): void
    {
        $meeting = $this->meeting(['kind' => MeetingKind::Agm]);

        $this->actingAs($this->admin)->get("/admin/voting/new?meeting={$meeting->id}")->assertOk()->assertSee('For meeting (optional)');
        $this->actingAs($this->admin)->post('/admin/voting', [
            'question' => 'Approve the accounts?', 'options' => [['label' => 'Yes'], ['label' => 'No']],
            'closes_at' => now()->addDays(5)->format('Y-m-d\TH:i'), 'meeting_id' => $meeting->id,
        ])->assertRedirect();

        $this->assertSame(1, $meeting->polls()->count());
        $this->actingAs($this->member())->get("/app/meetings/{$meeting->id}")->assertOk()->assertSee('Approve the accounts?');
    }
}
