<?php

namespace Tests\Feature;

use App\Enums\FamilyStatus;
use App\Enums\Role;
use App\Models\Family;
use App\Models\Poll;
use App\Models\PollBallot;
use App\Models\User;
use App\Polls\BallotBox;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * AGM voting: one secret vote per active family; the committee opens, watches and closes.
 */
class VotingTest extends TestCase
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

    private function member(FamilyStatus $status = FamilyStatus::Active): User
    {
        $user = User::factory()->forFamily()->create();
        $user->family?->update(['status' => $status]);
        $user->assignRole(Role::Member->value);

        return $user->refresh();
    }

    private function poll(array $data = []): Poll
    {
        return app(BallotBox::class)->open([
            'question' => 'Sample question?',
            'closes_at' => now()->addDays(3),
            ...$data,
        ], [['label' => 'Yes'], ['label' => 'No']], $this->admin);
    }

    public function test_the_secretary_opens_a_poll_from_the_console(): void
    {
        $this->actingAs($this->admin)->get('/admin/voting/new')->assertOk();

        $this->actingAs($this->admin)->post('/admin/voting', [
            'question' => 'New hall paint colour?',
            'options' => [['label' => 'White'], ['label' => 'Cream'], ['label' => '']],
            'closes_at' => now()->addDays(5)->format('Y-m-d\TH:i'),
        ])->assertRedirect();

        $poll = Poll::query()->sole();
        $this->assertCount(2, $poll->options);
        $this->assertSame(2, $poll->tallies()->count());
        $this->actingAs($this->admin)->get('/admin/voting')->assertOk()->assertSee('New hall paint colour?');
        $this->actingAs($this->admin)->get("/admin/voting/{$poll->id}")->assertOk()->assertSee('White');
    }

    public function test_choices_must_be_different_and_voting_must_close_in_the_future(): void
    {
        $this->actingAs($this->admin)->post('/admin/voting', [
            'question' => 'Same twice?', 'options' => [['label' => 'Yes'], ['label' => 'yes']], 'closes_at' => now()->addDay()->format('Y-m-d\TH:i'),
        ])->assertSessionHasErrors('options');

        $this->actingAs($this->admin)->post('/admin/voting', [
            'question' => 'In the past?', 'options' => [['label' => 'Yes'], ['label' => 'No']], 'closes_at' => now()->subDay()->format('Y-m-d\TH:i'),
        ])->assertSessionHasErrors('closes_at');

        $this->assertSame(0, Poll::query()->count());
    }

    public function test_only_polls_manage_opens_and_closes_but_the_committee_may_look(): void
    {
        $poll = $this->poll();
        $treasurer = User::factory()->committee()->create();
        $treasurer->assignRole(Role::Treasurer->value);

        $this->actingAs($treasurer)->get('/admin/voting')->assertOk();
        $this->actingAs($treasurer)->get("/admin/voting/{$poll->id}")->assertOk();
        $this->actingAs($treasurer)->get('/admin/voting/new')->assertForbidden();
        $this->actingAs($treasurer)->post("/admin/voting/{$poll->id}/close")->assertForbidden();

        // Members never reach the console pages.
        $this->actingAs($this->member())->post("/admin/voting/{$poll->id}/close")->assertForbidden();
    }

    public function test_a_family_votes_once_and_the_ballot_is_secret(): void
    {
        $poll = $this->poll();
        $member = $this->member();
        [$yes, $no] = array_column($poll->options, 'key');

        $this->actingAs($member)->get('/app')->assertOk()->assertSee('Sample question?');
        $this->actingAs($member)->get("/app/voting/{$poll->id}")->assertOk()->assertSee('Cast vote');
        $this->actingAs($member)->post("/app/voting/{$poll->id}", ['choice' => $yes])->assertSessionHas('status');

        // A second vote from the same family (another phone) is refused.
        $other = User::factory()->create(['family_id' => $member->family_id]);
        $other->assignRole(Role::Member->value);
        $this->actingAs($other)->post("/app/voting/{$poll->id}", ['choice' => $no])->assertSessionHas('error');

        $this->assertSame(1, PollBallot::query()->count());
        $this->assertSame([1, 0], array_column($poll->results(), 'votes'));

        // Nothing stored links a family to its choice.
        $this->assertNotContains('choice', Schema::getColumnListing('poll_ballots'));
        $this->assertNotContains('family_id', Schema::getColumnListing('poll_tallies'));

        // Results stay hidden from members until voting closes.
        $this->actingAs($member)->get("/app/voting/{$poll->id}")->assertSee('Your family has voted')->assertDontSee('Most votes');
        app(BallotBox::class)->close($poll, $this->admin);
        $this->actingAs($member)->get("/app/voting/{$poll->id}")->assertSee('Most votes')->assertSee('1 of 1 families voted.');
    }

    public function test_votes_are_refused_when_closed_not_started_lapsed_or_not_a_choice(): void
    {
        $member = $this->member();
        $poll = $this->poll();

        $this->actingAs($member)->post("/app/voting/{$poll->id}", ['choice' => 'made-up'])->assertSessionHas('error');
        $this->actingAs($this->member(FamilyStatus::Lapsed))->post("/app/voting/{$poll->id}", ['choice' => $poll->options[0]['key']])->assertSessionHas('error');

        $later = $this->poll(['opens_at' => now()->addDay()]);
        $this->actingAs($member)->get("/app/voting/{$later->id}")->assertNotFound();
        $this->actingAs($member)->post("/app/voting/{$later->id}", ['choice' => $later->options[0]['key']])->assertSessionHas('error');

        $this->actingAs($this->admin)->post("/admin/voting/{$poll->id}/close")->assertSessionHas('status');
        $this->actingAs($member)->post("/app/voting/{$poll->id}", ['choice' => $poll->options[0]['key']])->assertSessionHas('error');

        $this->assertSame(0, PollBallot::query()->count());
    }

    public function test_a_poll_can_be_deleted_only_before_anyone_votes(): void
    {
        $poll = $this->poll();
        app(BallotBox::class)->vote($poll, $this->member(), $poll->options[0]['key']);

        $this->actingAs($this->admin)->delete("/admin/voting/{$poll->id}")->assertSessionHas('error');
        $this->assertModelExists($poll);

        $empty = $this->poll();
        $this->actingAs($this->admin)->delete("/admin/voting/{$empty->id}")->assertRedirect('/admin/voting');
        $this->assertModelMissing($empty);
    }

    public function test_turnout_counts_active_families(): void
    {
        $poll = $this->poll();
        $this->member();
        $this->member(FamilyStatus::Lapsed);
        Family::factory()->create(['status' => FamilyStatus::Active]);

        $this->assertSame(['eligible' => 2, 'voted' => 0, 'percent' => 0], app(BallotBox::class)->turnout($poll));
    }
}
