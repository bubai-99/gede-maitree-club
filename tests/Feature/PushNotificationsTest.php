<?php

namespace Tests\Feature;

use App\Contracts\PushSender;
use App\Enums\EnquiryKind;
use App\Enums\MeetingKind;
use App\Enums\Role;
use App\Meetings\MinuteBook;
use App\Models\Enquiry;
use App\Models\Notice;
use App\Models\PushSubscription;
use App\Models\User;
use App\Polls\BallotBox;
use App\Push\ClubNotifications;
use App\Push\PushMessage;
use Database\Seeders\BookSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Web push: subscribing, who gets which notification (in their language), gone browsers
 * removed, nothing sent for a rolled-back change, and the Secretary's message to members.
 */
class PushNotificationsTest extends TestCase
{
    use RefreshDatabase;

    /** @var object{sent: list<array{user: int, message: PushMessage}>, gone: list<string>} */
    private object $sender;

    private User $admin;

    private const ENDPOINT = 'https://fcm.googleapis.com/fcm/send/sample-';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RoleSeeder::class, BookSeeder::class]);
        config(['services.webpush.public_key' => 'BSamplePublicKey', 'services.webpush.private_key' => 'SamplePrivateKey']);

        $this->sender = new class implements PushSender
        {
            public array $sent = [];

            public array $gone = [];

            public function send(PushSubscription $subscription, PushMessage $message): bool
            {
                if (in_array($subscription->endpoint, $this->gone, true)) {
                    return false;
                }
                $this->sent[] = ['user' => $subscription->user_id, 'message' => $message];

                return true;
            }
        };
        $this->app->instance(PushSender::class, $this->sender);

        $this->admin = User::factory()->committee()->create();
        $this->admin->assignRole(Role::Admin->value);
    }

    private function member(string $locale = 'en'): User
    {
        $user = User::factory()->forFamily()->create(['locale' => $locale]);
        $user->assignRole(Role::Member->value);
        $this->subscribe($user);

        return $user;
    }

    private function subscribe(User $user, ?string $endpoint = null): PushSubscription
    {
        $endpoint ??= self::ENDPOINT.$user->id;

        return PushSubscription::query()->create([
            'user_id' => $user->id, 'endpoint' => $endpoint, 'endpoint_hash' => PushSubscription::hashEndpoint($endpoint),
            'public_key' => 'BKey', 'auth_token' => 'auth',
        ]);
    }

    /**
     * @return list<int>
     */
    private function recipients(): array
    {
        return array_values(array_unique(array_column($this->sender->sent, 'user')));
    }

    public function test_a_browser_subscribes_and_unsubscribes(): void
    {
        $member = User::factory()->forFamily()->create();
        $member->assignRole(Role::Member->value);
        $payload = ['endpoint' => 'https://fcm.googleapis.com/fcm/send/abc123', 'keys' => ['p256dh' => 'BNcRdreALRFX', 'auth' => 'tBHItJI5svbpez7KI4CCXg']];

        $this->actingAs($member)->postJson('/push/subscription', $payload)->assertOk()->assertJson(['on' => true]);
        $this->assertSame($member->id, PushSubscription::query()->sole()->user_id);

        // Someone else signs in on the same phone: the browser moves to them.
        $other = User::factory()->forFamily()->create();
        $this->actingAs($other)->postJson('/push/subscription', $payload)->assertOk();
        $this->assertSame($other->id, PushSubscription::query()->sole()->user_id);

        $this->actingAs($other)->deleteJson('/push/subscription', ['endpoint' => $payload['endpoint']])->assertOk();
        $this->assertSame(0, PushSubscription::query()->count());
    }

    public function test_only_real_push_services_are_accepted(): void
    {
        $member = User::factory()->forFamily()->create();

        foreach (['https://evil.example.org/collect', 'http://fcm.googleapis.com/fcm/send/x', 'https://127.0.0.1/x', 'https://fcm.googleapis.com.evil.org/x'] as $endpoint) {
            $this->actingAs($member)->postJson('/push/subscription', ['endpoint' => $endpoint, 'keys' => ['p256dh' => 'BKey', 'auth' => 'auth']])
                ->assertStatus(422);
        }

        $this->actingAs($member)->postJson('/push/subscription', ['endpoint' => 'https://web.push.apple.com/QGuQ', 'keys' => ['p256dh' => 'BKey', 'auth' => 'auth']])->assertOk();
        $this->app['auth']->forgetGuards();
        $this->postJson('/push/subscription', [])->assertStatus(401);
    }

    public function test_signing_out_stops_this_browser(): void
    {
        $member = User::factory()->forFamily()->create();
        $member->assignRole(Role::Member->value);
        $payload = ['endpoint' => 'https://fcm.googleapis.com/fcm/send/shared-phone', 'keys' => ['p256dh' => 'BKey', 'auth' => 'auth']];

        $this->actingAs($member)->postJson('/push/subscription', $payload)->assertOk();
        $this->actingAs($member)->post('/app/logout')->assertRedirect();

        $this->assertSame(0, PushSubscription::query()->count());
    }

    public function test_members_hear_about_notices_votes_and_meetings_in_their_language(): void
    {
        $english = $this->member();
        $bengali = $this->member('bn');
        $lapsed = $this->member();
        $lapsed->family?->update(['status' => 'lapsed']);

        Notice::factory()->create(['title' => 'Sample notice', 'status' => 'published', 'published_at' => now()]);
        $this->assertEqualsCanonicalizing([$english->id, $bengali->id], $this->recipients());
        $titles = array_column(array_map(fn (array $s): array => ['user' => $s['user'], 'title' => $s['message']->title], $this->sender->sent), 'title', 'user');
        $this->assertSame('New notice', $titles[$english->id]);
        $this->assertSame(__('New notice', [], 'bn'), $titles[$bengali->id]);
        $this->assertNotSame('New notice', $titles[$bengali->id], 'The Bengali member gets it in Bengali.');

        $this->sender->sent = [];
        app(BallotBox::class)->open(['question' => 'Sample vote?', 'closes_at' => now()->addDay()], [['label' => 'Yes'], ['label' => 'No']], $this->admin);
        $this->assertEqualsCanonicalizing([$english->id, $bengali->id], $this->recipients());

        $this->sender->sent = [];
        app(MinuteBook::class)->schedule(['kind' => MeetingKind::Committee, 'title' => 'Committee only', 'starts_at' => now()->addDays(2)], $this->admin);
        $this->assertSame([], $this->sender->sent, 'Committee-only meetings do not notify members.');
        app(MinuteBook::class)->schedule(['kind' => MeetingKind::Agm, 'title' => 'Sample AGM', 'starts_at' => now()->addDays(9)], $this->admin);
        $this->assertCount(2, $this->sender->sent);
        $this->assertStringContainsString('/app/meetings/', $this->sender->sent[0]['message']->url);
    }

    public function test_a_family_hears_about_its_own_payment_only(): void
    {
        $member = $this->member();
        $neighbour = $this->member();
        $treasurer = User::factory()->committee()->create();
        $treasurer->assignRole(Role::Treasurer->value);
        $this->subscribe($treasurer);

        $this->actingAs($treasurer)->post('/admin/collect', ['family_id' => $member->family_id, 'months' => 1, 'mode' => 'cash']);

        $this->assertSame([$member->id], $this->recipients());
        $this->assertSame('Payment received', $this->sender->sent[0]['message']->title);
        $this->assertNotContains($neighbour->id, $this->recipients());
    }

    public function test_the_committee_hears_about_enquiries_for_their_role(): void
    {
        $cook = User::factory()->committee()->create();
        $cook->assignRole(Role::CateringInCharge->value);
        $this->subscribe($cook);
        $volunteer = User::factory()->committee()->create();
        $volunteer->assignRole(Role::Volunteer->value);
        $this->subscribe($volunteer);

        app(ClubNotifications::class)->enquiryReceived(Enquiry::factory()->create(['kind' => EnquiryKind::Catering, 'name' => 'Sample caller']));

        $this->assertSame([$cook->id], $this->recipients());
    }

    public function test_gone_browsers_are_removed_and_rolled_back_changes_notify_nobody(): void
    {
        $member = $this->member();
        $this->sender->gone[] = self::ENDPOINT.$member->id;

        app(ClubNotifications::class)->announce('Sample', 'Hello', route('member.home'));
        $this->assertSame(0, PushSubscription::query()->count());

        $member = $this->member();
        try {
            DB::transaction(function (): void {
                app(ClubNotifications::class)->announce('Never', 'Rolled back', route('member.home'));
                throw new \RuntimeException('rollback');
            });
        } catch (\RuntimeException) {
        }
        $this->assertSame([], $this->sender->sent);
    }

    public function test_the_secretary_sends_a_message_to_members(): void
    {
        $member = $this->member();

        $this->actingAs($this->admin)->get('/admin/notify')->assertOk()->assertSee('1 families on 1 phones');
        $this->actingAs($this->admin)->post('/admin/notify', ['title' => 'Bhog at 1 pm', 'body' => 'Sample: bhog moves to 1 pm today.', 'link' => 'member.notices.index'])
            ->assertSessionHas('status');

        $this->assertSame([$member->id], $this->recipients());
        $this->assertSame(route('member.notices.index'), $this->sender->sent[0]['message']->url);
        $this->assertDatabaseHas('activity_log', ['log_name' => 'notifications', 'event' => 'sent']);

        $treasurer = User::factory()->committee()->create();
        $treasurer->assignRole(Role::Treasurer->value);
        $this->actingAs($treasurer)->get('/admin/notify')->assertForbidden();
    }

    public function test_nothing_is_offered_or_sent_without_vapid_keys(): void
    {
        config(['services.webpush.public_key' => null]);
        $member = $this->member();

        app(ClubNotifications::class)->announce('Sample', 'Hello', route('member.home'));
        $this->assertSame([], $this->sender->sent);
        $this->actingAs($member)->get('/app/profile')->assertOk()->assertDontSee('Notifications on this phone');
        $this->actingAs($member)->postJson('/push/subscription', ['endpoint' => 'https://fcm.googleapis.com/x', 'keys' => ['p256dh' => 'B', 'auth' => 'a']])->assertNotFound();
    }
}
