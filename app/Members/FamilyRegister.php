<?php

namespace App\Members;

use App\Enums\FamilyStatus;
use App\Enums\Role;
use App\Import\DataImporter;
use App\Models\Family;
use App\Models\Member;
use App\Models\User;
use App\Support\SiteSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * The membership register kept by hand in the console: add a family with its head and household,
 * change details, add or remove members, and the family's sign-in accounts. Families are never
 * deleted (their dues and receipts stay); a family that leaves is marked "Left".
 */
class FamilyRegister
{
    public const PREFIX = 'MC-';

    /**
     * The next free family number: MC- and one more than the highest MC-number so far.
     */
    public function nextFamilyNo(): string
    {
        $highest = Family::query()->where('family_no', 'like', self::PREFIX.'%')->pluck('family_no')
            ->map(fn (string $no): int => ctype_digit($n = substr($no, strlen(self::PREFIX))) ? (int) $n : 0)
            ->max() ?? 0;

        return self::PREFIX.str_pad((string) ($highest + 1), 4, '0', STR_PAD_LEFT);
    }

    /**
     * @param  array<string, mixed>  $family  family columns
     * @param  array<string, mixed>  $head  name, name_bn, dob, blood_group
     * @param  list<array<string, mixed>>  $members  others in the household
     */
    public function create(array $family, array $head, array $members, User $by): Family
    {
        return DB::transaction(function () use ($family, $head, $members, $by): Family {
            $record = Family::query()->create([...$this->withAreaBn($family), 'status' => $family['status'] ?? FamilyStatus::Active->value]);

            $this->addMember($record, [...$head, 'name' => $record->head_name, 'name_bn' => $record->head_name_bn, 'relation' => 'Self', 'relation_bn' => 'নিজে', 'phone' => $record->phone, 'is_head' => true], $by, log: false);
            foreach ($members as $member) {
                $this->addMember($record, $member, $by, log: false);
            }

            activity('members')->performedOn($record)->causedBy($by)->event('created')
                ->log("Family added: {$record->family_no} {$record->head_name}");

            return $record;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Family $family, array $data, User $by): Family
    {
        return DB::transaction(function () use ($family, $data, $by): Family {
            $old = $family->only(array_keys($data));
            $family->update($this->withAreaBn($data));

            // The head's own line follows the family's head name and phone.
            $family->members()->where('is_head', true)->update(array_filter([
                'name' => $family->head_name, 'name_bn' => $family->head_name_bn, 'phone' => $family->phone,
            ], fn ($v): bool => $v !== null));

            activity('members')->performedOn($family)->causedBy($by)->event('updated')
                ->withProperties(['old' => $old, 'attributes' => $family->only(array_keys($data))])
                ->log("Family changed: {$family->family_no}");

            return $family;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function addMember(Family $family, array $data, User $by, bool $log = true): Member
    {
        $member = Member::query()->create([
            ...array_intersect_key($data, array_flip(['name', 'name_bn', 'relation', 'relation_bn', 'dob', 'phone', 'blood_group'])),
            'family_id' => $family->id,
            'is_head' => (bool) ($data['is_head'] ?? false),
            'member_no' => $this->nextMemberNo($family),
        ]);

        if ($member->is_head) {
            $this->makeHead($family, $member, $by, log: false);
        }
        if ($log) {
            activity('members')->performedOn($family)->causedBy($by)->event('member_added')->log("Member added to {$family->family_no}: {$member->name}");
        }

        return $member;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateMember(Member $member, array $data, User $by): Member
    {
        $member->update(array_intersect_key($data, array_flip(['name', 'name_bn', 'relation', 'relation_bn', 'dob', 'phone', 'blood_group'])));

        if (($data['is_head'] ?? false) && ! $member->is_head) {
            $this->makeHead($member->family, $member, $by);
        } elseif ($member->is_head) {
            $member->family->update(['head_name' => $member->name, 'head_name_bn' => $member->name_bn]);
        }

        activity('members')->performedOn($member->family)->causedBy($by)->event('member_changed')->log("Member changed in {$member->family->family_no}: {$member->name}");

        return $member;
    }

    /**
     * @throws MemberException
     */
    public function removeMember(Member $member, User $by): void
    {
        if ($member->is_head) {
            throw new MemberException('Make someone else the head before removing the head of the family.');
        }

        $family = $member->family;
        $name = $member->name;
        $member->delete();

        activity('members')->performedOn($family)->causedBy($by)->event('member_removed')->log("Member removed from {$family->family_no}: {$name}");
    }

    public function makeHead(Family $family, Member $member, User $by, bool $log = true): void
    {
        DB::transaction(function () use ($family, $member, $by, $log): void {
            Member::query()->where('family_id', $family->id)->whereKeyNot($member->id)->update(['is_head' => false]);
            $member->forceFill(['is_head' => true])->save();
            $family->update(['head_name' => $member->name, 'head_name_bn' => $member->name_bn]);

            if ($log) {
                activity('members')->performedOn($family)->causedBy($by)->event('head')->log("New head of {$family->family_no}: {$member->name}");
            }
        });
    }

    /**
     * A member sign-in account for the family. Returns the temporary password (shown once).
     *
     * @throws MemberException
     */
    public function makeAccount(Family $family, string $name, string $phone, ?string $email, User $by): string
    {
        if (User::query()->where('phone', $phone)->exists()) {
            throw new MemberException('This mobile number already has an account.');
        }
        if ($email !== null && User::query()->where('email', $email)->exists()) {
            throw new MemberException('This email already has an account.');
        }

        $password = DataImporter::temporaryPassword();
        $user = User::query()->create([
            'name' => $name,
            'phone' => $phone,
            'email' => $email ?? Str::lower((string) preg_replace('/[^A-Za-z0-9]+/', '-', $family->family_no)).'-'.Str::lower(Str::random(4)).'@members.invalid',
            'password' => Hash::make($password),
            'family_id' => $family->id,
            'locale' => 'bn',
        ]);
        $user->assignRole(Role::Member->value);

        activity('members')->performedOn($family)->causedBy($by)->event('account')->log("Sign-in account made for {$family->family_no}: {$name}");

        return $password;
    }

    /**
     * A new temporary password for a member who lost theirs; every device they were signed in on
     * is signed out. Only for member accounts of this family, never a committee account.
     *
     * @throws MemberException
     */
    public function resetPassword(Family $family, User $user, User $by): string
    {
        if ($user->family_id !== $family->id || $user->is_committee) {
            throw new MemberException('Only a member account of this family can be reset here.');
        }

        $password = DataImporter::temporaryPassword();
        $user->forceFill(['password' => Hash::make($password), 'remember_token' => Str::random(60)])->save();

        if (config('session.driver') === 'database') {
            DB::table((string) config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
        }

        activity('members')->performedOn($family)->causedBy($by)->event('password_reset')->log("Temporary password given to {$user->name} ({$family->family_no})");

        return $password;
    }

    private function nextMemberNo(Family $family): string
    {
        $used = Member::query()->where('family_id', $family->id)->pluck('member_no')
            ->map(fn (?string $no): int => (int) Str::afterLast((string) $no, '-'))->max() ?? 0;

        for ($n = $used + 1; ; $n++) {
            $candidate = $family->family_no.'-'.$n;
            if (! Member::query()->where('member_no', $candidate)->exists()) {
                return $candidate;
            }
        }
    }

    /**
     * A lane picked from the club's list also gets its Bengali name.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function withAreaBn(array $data): array
    {
        if (array_key_exists('area', $data) && ! array_key_exists('area_bn', $data)) {
            $lane = collect(app(SiteSettings::class)->areaList())->firstWhere('name', $data['area']);
            $data['area_bn'] = $lane['name_bn'] ?? null;
        }

        return $data;
    }
}
