<?php

namespace Tests\Feature;

use App\Enums\EnquiryKind;
use App\Enums\FamilyStatus;
use App\Enums\Role;
use App\Models\Enquiry;
use App\Models\Family;
use App\Models\Member;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Console → Families: the register by hand (add, change, members, accounts), for members.manage.
 */
class FamiliesConsoleTest extends TestCase
{
    use RefreshDatabase;

    private User $treasurer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->treasurer = User::factory()->committee()->create();
        $this->treasurer->assignRole(Role::Treasurer->value);
    }

    private function family(): Family
    {
        $family = Family::factory()->create(['family_no' => 'MC-0120', 'head_name' => 'Sample Head', 'phone' => '9830000120']);
        Member::query()->create(['family_id' => $family->id, 'name' => 'Sample Head', 'is_head' => true, 'member_no' => 'MC-0120-1']);

        return $family;
    }

    private function slipPassword(string $html): string
    {
        preg_match('/data-temp-password>([a-z2-9]{5}-[a-z2-9]{5})</', $html, $m);

        return $m[1] ?? '';
    }

    public function test_the_treasurer_adds_a_family_with_its_household_and_an_account(): void
    {
        $this->family();
        $this->actingAs($this->treasurer)->get('/admin/families/new')->assertOk()->assertSee('MC-0121');

        $response = $this->actingAs($this->treasurer)->post('/admin/families', [
            'family_no' => 'mc-0121', 'head_name' => 'New Sample Head', 'phone' => '98300 00121', 'area' => 'School Road',
            'dob' => '1980-05-01', 'blood_group' => 'A+', 'make_account' => '1',
            'members' => [['name' => 'Sample Wife', 'relation' => 'Wife', 'dob' => '1984-02-02'], ['name' => '', 'relation' => '']],
        ]);

        $family = Family::query()->where('family_no', 'MC-0121')->sole();
        $response->assertRedirect(route('admin.families.show', $family));
        $this->assertSame(FamilyStatus::Active, $family->status);
        $this->assertSame(['MC-0121-1', 'MC-0121-2'], $family->members()->orderBy('id')->pluck('member_no')->all());
        $this->assertTrue($family->members()->where('member_no', 'MC-0121-1')->sole()->is_head);

        // The temporary password is shown once on the family page, and works.
        $page = $this->actingAs($this->treasurer)->get(route('admin.families.show', $family))->assertOk()->getContent();
        $password = $this->slipPassword((string) $page);
        $user = User::query()->where('phone', '9830000121')->sole();
        $this->assertTrue(Hash::check($password, $user->password));
        $this->assertTrue($user->hasRole(Role::Member->value));
        $this->assertSame('', $this->slipPassword((string) $this->actingAs($this->treasurer)->get(route('admin.families.show', $family))->getContent()));
    }

    public function test_family_numbers_are_unique(): void
    {
        $this->family();

        $this->actingAs($this->treasurer)->post('/admin/families', ['family_no' => 'MC-0120', 'head_name' => 'Duplicate'])->assertSessionHasErrors('family_no');
        $this->assertSame(1, Family::query()->count());
    }

    public function test_a_membership_application_becomes_a_family(): void
    {
        $enquiry = Enquiry::factory()->create([
            'kind' => EnquiryKind::Join, 'name' => 'Applicant Sample', 'phone' => '9830000777',
            'payload' => ['address' => '7 Sample Lane', 'area' => 'School Road', 'dob' => '1990-01-01', 'members' => [['name' => 'Applicant Child', 'relation' => 'Son']]],
        ]);

        $this->actingAs($this->treasurer)->get("/admin/enquiries/{$enquiry->id}")->assertSee('Make a family from this');
        $this->actingAs($this->treasurer)->get("/admin/families/new?enquiry={$enquiry->id}")->assertOk()
            ->assertSee('Applicant Sample')->assertSee('7 Sample Lane')->assertSee('Applicant Child');

        $this->actingAs($this->treasurer)->post('/admin/families', [
            'family_no' => 'MC-0500', 'head_name' => 'Applicant Sample', 'phone' => '9830000777', 'enquiry_id' => $enquiry->id,
        ])->assertRedirect();

        $this->assertNotNull($enquiry->refresh()->handled_at);
    }

    public function test_details_status_and_members_are_changed(): void
    {
        $family = $this->family();

        $this->actingAs($this->treasurer)->put("/admin/families/{$family->id}", [
            'head_name' => 'Sample Head Renamed', 'phone' => '9830000999', 'status' => 'lapsed',
        ])->assertRedirect();
        $family->refresh();
        $this->assertSame(FamilyStatus::Lapsed, $family->status);
        $this->assertSame('Sample Head Renamed', $family->members()->where('is_head', true)->value('name'), 'The head member follows.');

        $this->actingAs($this->treasurer)->post("/admin/families/{$family->id}/members", ['name' => 'Sample Son', 'relation' => 'Son', 'blood_group' => 'O+'])->assertSessionHas('status');
        $son = Member::query()->where('name', 'Sample Son')->sole();
        $this->assertSame('MC-0120-2', $son->member_no);

        // The head cannot be removed; making the son head moves it.
        $head = $family->members()->where('is_head', true)->sole();
        $this->actingAs($this->treasurer)->delete("/admin/families/{$family->id}/members/{$head->id}")->assertSessionHas('error');
        $this->actingAs($this->treasurer)->put("/admin/families/{$family->id}/members/{$son->id}", ['name' => 'Sample Son', 'is_head' => '1'])->assertSessionHas('status');
        $this->assertSame('Sample Son', $family->refresh()->head_name);
        $this->actingAs($this->treasurer)->delete("/admin/families/{$family->id}/members/{$head->id}")->assertSessionHas('status');
        $this->assertSame(1, $family->members()->count());

        // A member of another family cannot be reached through this family.
        $other = Family::factory()->create(['family_no' => 'MC-0130']);
        $stranger = Member::query()->create(['family_id' => $other->id, 'name' => 'Stranger', 'member_no' => 'MC-0130-1']);
        $this->actingAs($this->treasurer)->delete("/admin/families/{$family->id}/members/{$stranger->id}")->assertNotFound();
        $this->assertModelExists($stranger);
    }

    public function test_a_lost_password_is_replaced_and_old_sessions_end(): void
    {
        $family = $this->family();
        $member = User::factory()->create(['family_id' => $family->id, 'phone' => '9830000120', 'password' => 'old-password-1']);

        $this->actingAs($this->treasurer)->post("/admin/families/{$family->id}/accounts/{$member->id}/password")->assertSessionHas('status');
        $password = $this->slipPassword((string) $this->actingAs($this->treasurer)->get(route('admin.families.show', $family))->getContent());
        $this->assertTrue(Hash::check($password, $member->refresh()->password));

        // Never a committee account, never someone outside the family.
        $outsider = User::factory()->forFamily()->create();
        $this->actingAs($this->treasurer)->post("/admin/families/{$family->id}/accounts/{$outsider->id}/password")->assertSessionHas('error');
        $this->actingAs($this->treasurer)->post("/admin/families/{$family->id}/accounts/{$this->treasurer->id}/password")->assertSessionHas('error');
    }

    public function test_an_account_needs_a_free_mobile_number(): void
    {
        $family = $this->family();
        User::factory()->create(['phone' => '9830000555']);

        $this->actingAs($this->treasurer)->post("/admin/families/{$family->id}/accounts", ['name' => 'Someone', 'phone' => '9830000555'])->assertSessionHas('error');
        $this->actingAs($this->treasurer)->post("/admin/families/{$family->id}/accounts", ['name' => 'Sample Head', 'phone' => '9830000120'])->assertSessionHas('status');
        $this->assertSame($family->id, User::query()->where('phone', '9830000120')->value('family_id'));
    }

    public function test_the_list_searches_and_only_members_manage_sees_it(): void
    {
        $this->family();
        Family::factory()->create(['family_no' => 'MC-0140', 'head_name' => 'Another Sample']);

        $this->actingAs($this->treasurer)->get('/admin/families?q=0120')->assertOk()->assertSee('Sample Head')->assertDontSee('Another Sample');
        $this->actingAs($this->treasurer)->get('/admin/families?q=9830000120')->assertOk()->assertSee('MC-0120');

        $volunteer = User::factory()->committee()->create();
        $volunteer->assignRole(Role::Volunteer->value);
        $this->actingAs($volunteer)->get('/admin/families')->assertForbidden();
        $this->actingAs($volunteer)->post('/admin/families', ['family_no' => 'MC-0999', 'head_name' => 'X'])->assertForbidden();
    }
}
