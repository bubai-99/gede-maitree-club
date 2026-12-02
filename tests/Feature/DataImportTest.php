<?php

namespace Tests\Feature;

use App\Enums\BookCode;
use App\Enums\DueStatus;
use App\Enums\FamilyStatus;
use App\Enums\LedgerHead;
use App\Enums\LedgerType;
use App\Enums\Role;
use App\Models\Book;
use App\Models\Due;
use App\Models\Family;
use App\Models\LedgerEntry;
use App\Models\Member;
use App\Models\User;
use App\Payments\Khata;
use App\Payments\Reports;
use Database\Seeders\BookSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Data import: families, members and unpaid months from CSV (preview, then confirm; the same
 * file twice changes nothing), sign-in accounts with one-time passwords, opening balances.
 */
class DataImportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RoleSeeder::class, BookSeeder::class]);
        Storage::fake('local');
        $this->admin = User::factory()->committee()->create();
        $this->admin->assignRole(Role::Admin->value);
    }

    /**
     * Upload a CSV (rows joined with newlines) and return the preview URL.
     */
    private function upload(string $kind, string $csv): string
    {
        $response = $this->actingAs($this->admin)->post('/admin/import', [
            'kind' => $kind,
            'file' => UploadedFile::fake()->createWithContent($kind.'.csv', "\xEF\xBB\xBF".$csv),
        ])->assertRedirect();

        return (string) $response->headers->get('Location');
    }

    public function test_families_are_checked_then_imported_and_a_second_import_changes_nothing(): void
    {
        $csv = "Family No.,Head Name,Mobile,Area,Joined\n"
            ."mc-0301,Sample Head A,+91 98300 11111,School Road,15/04/2019\n"
            ."MC-0302,Sample Head B,,Pukur Par,2021-06-01\n"
            ."MC-0303,,9830011112,,\n"            // no name
            ."MC-0304,Sample Head D,12345,,\n"     // bad mobile
            ."MC-0301,Sample Head A again,,,\n";   // same family twice

        $preview = $this->upload('families', $csv);
        $this->actingAs($this->admin)->get($preview)->assertOk()
            ->assertSee('Name of the head of the family is missing.')
            ->assertSee('is not a 10-digit Indian mobile number')
            ->assertSee('Same as line 2.')
            ->assertSee('Import 2 rows');

        $this->assertSame(0, Family::query()->count(), 'Nothing is saved before confirming.');

        $this->actingAs($this->admin)->post($preview)->assertRedirect(route('admin.import.index'));
        $family = Family::query()->where('family_no', 'MC-0301')->sole();
        $this->assertSame('9830011111', $family->phone);
        $this->assertSame('2019-04-15', $family->joined_on?->toDateString());
        $this->assertSame(FamilyStatus::Active, $family->status);
        $this->assertSame('MC-0301-1', $family->members()->sole()->member_no, 'The head is added as the first member.');
        $this->assertSame(2, Family::query()->count());

        // The same file again: nothing new.
        $again = $this->upload('families', $csv);
        $this->actingAs($this->admin)->get($again)->assertOk()->assertSee('Import 0 rows', false);
        $this->assertDatabaseHas('activity_log', ['log_name' => 'import', 'event' => 'imported']);
    }

    public function test_a_blank_cell_never_wipes_what_is_there(): void
    {
        Family::factory()->create(['family_no' => 'MC-0310', 'head_name' => 'Old Name', 'area' => 'School Road', 'status' => FamilyStatus::Lapsed]);

        $this->actingAs($this->admin)->post($this->upload('families', "family_no,head_name,area,status\nMC-0310,New Name,,\n"));

        $family = Family::query()->where('family_no', 'MC-0310')->sole();
        $this->assertSame('New Name', $family->head_name);
        $this->assertSame('School Road', $family->area);
        $this->assertSame(FamilyStatus::Lapsed, $family->status);
    }

    public function test_accounts_with_temporary_passwords_are_shown_once(): void
    {
        $preview = $this->upload('families', "family_no,head_name,phone\nMC-0320,Sample Head,9830022222\nMC-0321,No Phone Head,\n");
        $this->actingAs($this->admin)->post($preview, ['make_accounts' => '1'])->assertRedirect(route('admin.import.accounts'));

        $page = $this->actingAs($this->admin)->get('/admin/import/accounts')->assertOk()->assertSee('MC-0320')->assertDontSee('No Phone Head');
        preg_match('/tracking-wider">([a-z2-9]{5}-[a-z2-9]{5})</', (string) $page->getContent(), $match);
        $match = [$match[1] ?? ''];
        $user = User::query()->where('phone', '9830022222')->sole();
        $this->assertTrue(Hash::check($match[0], $user->password), 'The slip shows the real temporary password.');
        $this->assertTrue($user->hasRole(Role::Member->value));
        $this->assertSame(Family::query()->where('family_no', 'MC-0320')->value('id'), $user->family_id);

        // Shown once only.
        $this->actingAs($this->admin)->get('/admin/import/accounts')->assertRedirect(route('admin.import.index'));

        // The member signs in with it.
        $this->app['auth']->forgetGuards();
        $this->post('/app/login', ['login' => '9830022222', 'password' => $match[0]])->assertRedirect(route('member.home'));
    }

    public function test_members_find_their_family_and_get_numbers(): void
    {
        $family = Family::factory()->create(['family_no' => 'MC-0330']);
        Member::query()->create(['family_id' => $family->id, 'name' => 'Sample Head', 'is_head' => true, 'member_no' => 'MC-0330-1']);

        $preview = $this->upload('members', "family_no,name,relation,dob,blood_group,is_head\n"
            ."MC-0330,Sample Head,Self,1975-08-15,b +ve,yes\n"
            ."MC-0330,Sample Child,Son,26/01/2010,O Negative,no\n"
            ."MC-9999,Nobody,,,,\n"
            ."MC-0330,Bad Blood,,,X+,\n");

        $this->actingAs($this->admin)->get($preview)->assertSee('No family MC-9999')->assertSee('Blood group X+');
        $this->actingAs($this->admin)->post($preview);

        $this->assertSame('B+', Member::query()->where('name', 'Sample Head')->value('blood_group'));
        $child = Member::query()->where('name', 'Sample Child')->sole();
        $this->assertSame('MC-0330-2', $child->member_no);
        $this->assertSame('O-', $child->blood_group);
        $this->assertSame('2010-01-26', $child->dob?->toDateString());
        $this->assertSame(2, $family->members()->count());
    }

    public function test_old_unpaid_months_become_dues(): void
    {
        $family = Family::factory()->create(['family_no' => 'MC-0340']);
        Due::query()->create(['family_id' => $family->id, 'period' => '2026-09-01', 'amount' => 100, 'status' => DueStatus::Paid]);

        $preview = $this->upload('dues', "family_no,month,amount\n"
            ."MC-0340,2026-08,100\n"
            ."MC-0340,Sep 2026,100\n"                         // already paid: left alone
            .'MC-0340,'.now()->addMonths(2)->format('Y-m').",100\n" // future
            ."MC-0340,2026-07,\"₹1,000\"\n");                  // Excel quotes a number with a comma

        $this->actingAs($this->admin)->get($preview)->assertSee('Already paid in the app')->assertSee('is in the future');
        $this->actingAs($this->admin)->post($preview);

        $this->assertSame(DueStatus::Due, Due::query()->where('family_id', $family->id)->whereDate('period', '2026-08-01')->sole()->status);
        $this->assertSame(DueStatus::Paid, Due::query()->where('family_id', $family->id)->whereDate('period', '2026-09-01')->sole()->status);
        $this->assertSame(1000, Due::query()->where('family_id', $family->id)->whereDate('period', '2026-07-01')->sole()->amount);
        $this->assertSame(3, Due::query()->where('family_id', $family->id)->count());
    }

    public function test_a_file_without_the_needed_columns_is_refused(): void
    {
        $preview = $this->upload('dues', "family,when\nMC-0001,2026-01\n");

        $this->actingAs($this->admin)->get($preview)->assertOk()->assertSee('The file is missing columns: family_no, month, amount');
        $this->actingAs($this->admin)->post($preview)->assertStatus(422);
    }

    public function test_opening_balances_count_as_money_but_not_as_income(): void
    {
        $club = Book::forCode(BookCode::Club);

        $this->actingAs($this->admin)->post('/admin/import/opening', ['book' => $club->id, 'date' => now()->startOfMonth()->toDateString(), 'cash' => 5000, 'bank' => 120000])
            ->assertSessionHas('status');

        $position = app(Khata::class)->position($club);
        $this->assertSame(5000, $position['cash']);
        $this->assertSame(120000, $position['bank']);
        $this->assertSame(0, app(Khata::class)->totals($club, now()->startOfMonth(), now()->endOfMonth())['income']);
        $report = app(Reports::class)->incomeAndExpenditure(Reports::currentYear(), [$club->id])->first();
        $this->assertSame(0, $report['total_income']);

        // Set once only.
        $this->actingAs($this->admin)->post('/admin/import/opening', ['book' => $club->id, 'date' => now()->toDateString(), 'cash' => 1, 'bank' => 0])->assertSessionHas('error');
        $this->assertSame(2, LedgerEntry::query()->where('head', LedgerHead::OpeningBalance->value)->count());

        // Not offered for hand-written entries.
        $this->assertNotContains(LedgerHead::OpeningBalance, LedgerHead::forType(LedgerType::Income));
    }

    public function test_only_the_secretary_imports_and_uploads_stay_private(): void
    {
        $preview = $this->upload('families', "family_no,head_name\nMC-0350,Sample\n");

        $treasurer = User::factory()->committee()->create();
        $treasurer->assignRole(Role::Treasurer->value);
        $this->actingAs($treasurer)->get('/admin/import')->assertForbidden();
        $this->actingAs($treasurer)->get('/admin/import/template/families.csv')->assertForbidden();

        // Another admin's session cannot open this upload.
        $other = User::factory()->committee()->create();
        $other->assignRole(Role::Admin->value);
        $this->flushSession();
        $this->actingAs($other)->get($preview)->assertNotFound();
    }

    public function test_a_member_changes_the_temporary_password(): void
    {
        $member = User::factory()->forFamily()->create(['password' => 'abcde-fghjk']);
        $member->assignRole(Role::Member->value);

        $this->actingAs($member)->get('/app/profile')->assertOk()->assertSee('Change password');
        $this->actingAs($member)->put('/account/password', ['current_password' => 'wrong', 'password' => 'a-new-password', 'password_confirmation' => 'a-new-password'])
            ->assertSessionHasErrorsIn('password', 'current_password');
        $this->actingAs($member)->put('/account/password', ['current_password' => 'abcde-fghjk', 'password' => 'a-new-password', 'password_confirmation' => 'a-new-password'])
            ->assertSessionHas('status');

        $this->assertTrue(Hash::check('a-new-password', $member->refresh()->password));
        $this->assertDatabaseHas('activity_log', ['log_name' => 'auth', 'event' => 'password']);
    }

    public function test_templates_download_with_their_columns(): void
    {
        $csv = $this->actingAs($this->admin)->get('/admin/import/template/members.csv')->assertOk()->streamedContent();

        $this->assertStringStartsWith("\xEF\xBB\xBFfamily_no,name,name_bn,relation", $csv);
        $this->assertStringContainsString('Sample Child', $csv);
    }
}
