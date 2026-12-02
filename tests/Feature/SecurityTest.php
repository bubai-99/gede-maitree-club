<?php

namespace Tests\Feature;

use App\Contracts\OtpSender;
use App\Enums\BookCode;
use App\Enums\EnquiryKind;
use App\Enums\LedgerAccount;
use App\Enums\LedgerHead;
use App\Enums\LedgerType;
use App\Enums\Role;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\Book;
use App\Models\Enquiry;
use App\Models\Event;
use App\Models\Family;
use App\Models\LedgerEntry;
use App\Models\Payment;
use App\Models\SiteSetting;
use App\Models\User;
use App\Payments\UtrRegistry;
use App\Rules\UtrNotUsed;
use App\Support\Otp\OneTimeCodes;
use Database\Seeders\BookSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/**
 * Protections added after the security review: sign-in by code, UTRs across books, the UPI
 * ID, receipt lines in the khata and browser headers.
 */
class SecurityTest extends TestCase
{
    use RefreshDatabase;

    /** @var object{code: ?string} */
    private object $sender;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RoleSeeder::class, BookSeeder::class]);

        $this->sender = new class implements OtpSender
        {
            public ?string $code = null;

            public function send(string $phone, string $code): void
            {
                $this->code = $code;
            }
        };
        $this->app->instance(OtpSender::class, $this->sender);
    }

    private function user(Role $role, bool $inFamily = false): User
    {
        $user = User::factory()->committee()->create([
            'phone' => '9831734917',
            'password' => 'secret-pass-1',
            'family_id' => $inFamily ? Family::factory()->create()->id : null,
        ]);
        $user->assignRole($role->value);

        return $user;
    }

    private function wrongCode(): string
    {
        return $this->sender->code === '111111' ? '222222' : '111111';
    }

    public function test_a_one_time_code_opens_the_member_app_but_never_the_console(): void
    {
        $treasurer = $this->user(Role::Treasurer, inFamily: true);

        $this->post('/app/login/code', ['phone' => '9831734917']);
        $this->post('/app/login/code/verify', ['code' => $this->sender->code])->assertRedirect(route('member.home'));
        $this->assertAuthenticatedAs($treasurer);

        $this->get('/app')->assertOk();
        $this->get('/admin')->assertRedirect(route('admin.login'));
        $this->get('/admin/login')->assertOk();
        $this->post('/admin/khata', [])->assertForbidden();

        // The password opens the console.
        $this->post('/admin/login', ['login' => '9831734917', 'password' => 'secret-pass-1'])->assertRedirect(route('admin.dashboard'));
        $this->get('/admin')->assertOk();
    }

    public function test_a_stranger_cannot_lock_the_real_person_out_from_another_address(): void
    {
        $this->user(Role::Treasurer);

        foreach (range(1, LoginRequest::MAX_BEFORE_LOCKOUT) as $try) {
            $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.'.intdiv($try - 1, 4)])
                ->post('/admin/login', ['login' => '9831734917', 'password' => 'wrong']);
        }
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.0'])
            ->post('/admin/login', ['login' => '9831734917', 'password' => 'wrong'])->assertSessionHasErrors('login');

        // The treasurer, from home, still signs in.
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])
            ->post('/admin/login', ['login' => '9831734917', 'password' => 'secret-pass-1'])
            ->assertRedirect(route('admin.dashboard'));
    }

    public function test_a_spread_out_attack_locks_the_login_except_on_a_known_device(): void
    {
        $this->user(Role::Treasurer);

        foreach (range(1, LoginRequest::MAX_PER_LOGIN_HOUR) as $try) {
            $this->withServerVariables(['REMOTE_ADDR' => '10.0.'.intdiv($try, 250).'.'.($try % 250)])
                ->post('/admin/login', ['login' => '9831734917', 'password' => 'wrong']);
        }

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])
            ->post('/admin/login', ['login' => '9831734917', 'password' => 'secret-pass-1'])
            ->assertSessionHasErrors('login');
        $this->assertGuest();

        // The treasurer's own phone has signed in before: it is let through.
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])
            ->withCookie(LoginRequest::DEVICE_COOKIE, (string) json_encode([hash('sha256', '9831734917')]))
            ->post('/admin/login', ['login' => '9831734917', 'password' => 'secret-pass-1'])
            ->assertRedirect(route('admin.dashboard'))
            ->assertCookie(LoginRequest::DEVICE_COOKIE);
    }

    public function test_each_code_has_five_tries_counted_before_the_check(): void
    {
        $codes = app(OneTimeCodes::class);
        $codes->issue('9831734917');

        foreach (range(1, OneTimeCodes::MAX_TRIES) as $try) {
            $this->assertFalse($codes->verify('9831734917', $this->wrongCode()));
        }

        // The sixth try fails even with the right code, and the code is gone.
        $this->assertFalse($codes->verify('9831734917', (string) $this->sender->code));
    }

    public function test_a_new_code_does_not_give_a_fresh_daily_budget(): void
    {
        $codes = app(OneTimeCodes::class);

        foreach (range(1, OneTimeCodes::DAILY_FAILURES) as $i) {
            $codes->issue('9831734917');
            $this->assertFalse($codes->verify('9831734917', $this->wrongCode()));
        }

        $this->sender->code = null;
        $codes->issue('9831734917');
        $this->assertNull($this->sender->code, 'No code is sent to a locked-out number.');
        $this->assertTrue($codes->lockedOut('9831734917'));
    }

    public function test_codes_written_to_the_log_are_never_used_in_production(): void
    {
        config(['services.otp.driver' => 'log']);
        $this->app->detectEnvironment(fn () => 'production');

        $this->assertFalse(OneTimeCodes::available());
        $this->get('/app/login')->assertOk()->assertDontSee(__('Send code'));
    }

    public function test_one_utr_is_counted_in_one_book_only(): void
    {
        DB::table('chanda_entries')->insert([
            'donor_name' => 'Sample donor', 'amount' => 600, 'mode' => 'upi', 'upi_ref' => '412356789012',
            'receipt_no' => 'CH-26-9999', 'created_at' => now(), 'updated_at' => now(),
        ] + $this->chandaEventColumn());

        $this->assertSame('a chanda receipt', UtrRegistry::usedIn('4123 5678 9012'));
        $this->assertNull(UtrRegistry::usedIn('999956789012'));

        $this->assertTrue(Validator::make(['utr' => '412356789012'], ['utr' => [new UtrNotUsed]])->fails());
        $this->assertFalse(Validator::make(['utr' => '999956789012'], ['utr' => [new UtrNotUsed]])->fails());

        // Cancelled receipts do not hold their reference.
        DB::table('chanda_entries')->update(['cancelled_at' => now()]);
        $this->assertNull(UtrRegistry::usedIn('412356789012'));
    }

    public function test_only_someone_who_manages_fees_can_change_the_club_upi_id(): void
    {
        SiteSetting::query()->create(['key' => 'contact', 'value' => ['upi' => 'club@sbi']]);
        $form = fn (string $upi): array => ['contact' => [
            'address' => 'Sample address', 'phone' => '9830012345', 'whatsapp' => '919830012345', 'upi' => $upi,
        ]];

        $this->actingAs($this->user(Role::WebsiteEditor))->put('/admin/settings', $form('someone@ybl'))->assertSessionHasNoErrors();
        $this->assertSame('club@sbi', SiteSetting::query()->where('key', 'contact')->value('value')['upi']);

        $admin = User::factory()->committee()->create();
        $admin->assignRole(Role::Admin->value);
        $this->actingAs($admin)->put('/admin/settings', $form('newclub@sbi'))->assertSessionHasNoErrors();
        $this->assertSame('newclub@sbi', SiteSetting::query()->where('key', 'contact')->value('value')['upi']);
    }

    public function test_a_receipt_line_is_never_reversed_on_its_own(): void
    {
        $admin = User::factory()->committee()->create();
        $admin->assignRole(Role::Admin->value);

        $line = new LedgerEntry([
            'book_id' => Book::forCode(BookCode::Club)->id, 'entry_date' => now()->toDateString(), 'type' => LedgerType::Income,
            'account' => LedgerAccount::Cash, 'head' => LedgerHead::Subscription, 'amount' => 300,
        ]);
        $line->forceFill(['source_type' => Payment::class, 'source_id' => 1])->save();

        $this->actingAs($admin)->post(route('admin.khata.reverse', $line), ['note' => 'Trying to undo'])->assertSessionHas('error');
        $this->assertSame(1, LedgerEntry::query()->count());
    }

    public function test_enquiries_go_only_to_whoever_deals_with_them(): void
    {
        $catering = Enquiry::factory()->create(['kind' => EnquiryKind::Catering, 'name' => 'Catering Sample']);
        $join = Enquiry::factory()->create(['kind' => EnquiryKind::Join, 'name' => 'Join Sample']);

        $volunteer = User::factory()->committee()->create();
        $volunteer->assignRole(Role::Volunteer->value);
        $this->actingAs($volunteer)->get('/admin/enquiries')->assertForbidden();
        $this->actingAs($volunteer)->get("/admin/enquiries/{$join->id}")->assertForbidden();
        $this->actingAs($volunteer)->get('/admin')->assertOk()->assertDontSee('Join Sample');

        $cook = User::factory()->committee()->create();
        $cook->assignRole(Role::CateringInCharge->value);
        $this->actingAs($cook)->get('/admin/enquiries?show=all')->assertOk()->assertSee('Catering Sample')->assertDontSee('Join Sample');
        $this->actingAs($cook)->get("/admin/enquiries/{$catering->id}")->assertOk();
        $this->actingAs($cook)->get("/admin/enquiries/{$join->id}")->assertForbidden();

        $this->actingAs($this->user(Role::Treasurer))->get("/admin/enquiries/{$join->id}")->assertOk();
    }

    public function test_pages_carry_browser_protections(): void
    {
        $this->get('/')->assertOk()
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');

        $this->actingAs($this->user(Role::Treasurer))->get('/admin')->assertOk()
            ->assertHeader('Cache-Control', 'max-age=0, no-store, private');
    }

    /**
     * @return array<string, int>
     */
    private function chandaEventColumn(): array
    {
        $event = Event::factory()->create();

        return ['event_id' => $event->id];
    }
}
