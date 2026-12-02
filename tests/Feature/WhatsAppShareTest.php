<?php

namespace Tests\Feature;

use App\Enums\MeetingKind;
use App\Enums\NoticeAudience;
use App\Enums\Role;
use App\Meetings\MinuteBook;
use App\Models\Notice;
use App\Models\User;
use App\Polls\BallotBox;
use App\Support\WhatsAppShare;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * "Send to WhatsApp group" buttons: the message in Bengali and English with the right link.
 */
class WhatsAppShareTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->admin = User::factory()->committee()->create();
        $this->admin->assignRole(Role::Admin->value);
    }

    public function test_a_published_notice_is_shared_with_the_right_link(): void
    {
        $public = Notice::factory()->create(['title' => 'Sample notice', 'title_bn' => 'নমুনা নোটিস', 'summary' => 'Sample summary', 'audience' => NoticeAudience::Public, 'status' => 'published', 'published_at' => now()]);
        $members = Notice::factory()->create(['title' => 'Members sample', 'audience' => NoticeAudience::Members, 'status' => 'published', 'published_at' => now()]);

        $text = WhatsAppShare::notice($public);
        $this->assertStringContainsString('*নমুনা নোটিস*', $text);
        $this->assertStringContainsString('*Sample notice*', $text);
        $this->assertStringEndsWith(route('notices.show', $public), $text);
        $this->assertStringEndsWith(route('member.notices.show', $members), WhatsAppShare::notice($members));

        $this->actingAs($this->admin)->get(route('admin.notices.edit', ['notice' => $public]))->assertOk()->assertSee('Send to WhatsApp group')->assertSee('https://wa.me/?text=', false);

        $draft = Notice::factory()->create(['status' => 'draft']);
        $this->actingAs($this->admin)->get(route('admin.notices.edit', ['notice' => $draft]))->assertOk()->assertDontSee('Send to WhatsApp group');
    }

    public function test_a_meeting_notice_and_its_decisions_are_shared(): void
    {
        $book = app(MinuteBook::class);
        $agm = $book->schedule(['kind' => MeetingKind::Agm, 'title' => 'Sample AGM', 'starts_at' => now()->addDays(5), 'place' => 'Club room', 'agenda' => "1. **Accounts**\n2. Election"], $this->admin);

        $text = WhatsAppShare::meeting($agm);
        $this->assertStringContainsString('Sample AGM', $text);
        $this->assertStringContainsString('1. Accounts', $text, 'Markdown is turned into plain text.');
        $this->assertStringContainsString('আলোচ্যসূচি', $text);
        $this->assertStringEndsWith(route('member.meetings.show', $agm), $text);
        $this->actingAs($this->admin)->get("/admin/meetings/{$agm->id}")->assertSee('Send the meeting notice to WhatsApp');

        // A committee-only meeting has no member link to share.
        $closed = $book->schedule(['kind' => MeetingKind::Committee, 'title' => 'Committee only', 'starts_at' => now()->addDays(2)], $this->admin);
        $this->actingAs($this->admin)->get("/admin/meetings/{$closed->id}")->assertDontSee('to WhatsApp');

        $held = $book->schedule(['kind' => MeetingKind::Agm, 'title' => 'Held AGM', 'starts_at' => now()->subDay()], $this->admin);
        $book->writeMinutes($held, ['minutes' => 'Held.', 'minutes_bn' => null, 'decisions' => ['Accounts passed.'], 'decisions_bn' => [], 'attendees' => [], 'members_present' => 40], $this->admin);
        $book->publish($held, $this->admin);
        $this->assertStringContainsString('1. Accounts passed.', WhatsAppShare::minutes($held->refresh()));
        $this->actingAs($this->admin)->get("/admin/meetings/{$held->id}")->assertSee('Send the decisions to WhatsApp');
    }

    public function test_a_vote_and_its_result_are_shared(): void
    {
        $box = app(BallotBox::class);
        $poll = $box->open(['question' => 'Sample vote?', 'closes_at' => now()->addDays(3)], [['label' => 'Yes'], ['label' => 'No']], $this->admin);

        $this->assertStringContainsString('Voting is open: Sample vote?', WhatsAppShare::poll($poll));
        $this->actingAs($this->admin)->get("/admin/voting/{$poll->id}")->assertSee('Tell the WhatsApp group to vote');

        $box->close($poll, $this->admin);
        $this->assertStringContainsString('Yes: 0 (0%)', WhatsAppShare::poll($poll->refresh()));
        $this->actingAs($this->admin)->get("/admin/voting/{$poll->id}")->assertSee('Send the result to WhatsApp');
    }
}
