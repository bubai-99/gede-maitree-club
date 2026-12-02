<?php

namespace App\Import;

use App\Enums\DueStatus;
use App\Enums\FamilyStatus;
use App\Enums\Role;
use App\Models\Due;
use App\Models\Family;
use App\Models\Member;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Bringing the club's existing records in from spreadsheets: families, their members and
 * unpaid months. plan() checks every row and says what would happen (new, update, unchanged
 * or an error, with the reason); apply() does exactly that for the rows without errors, in one
 * transaction. Importing the same file twice changes nothing the second time.
 *
 * Optionally a member sign-in account is made for each family head with a mobile number, with
 * a temporary password returned once (for printed slips), never stored in readable form.
 */
class DataImporter
{
    public const BLOOD_GROUPS = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'];

    /**
     * @return list<array{line: int, action: string, key: string, errors: list<string>, notes: list<string>, data: array<string, mixed>}>
     */
    public function plan(ImportKind $kind, CsvSheet $sheet): array
    {
        $seen = [];
        $plans = [];

        foreach ($sheet->rows as $row) {
            $get = fn (string $column): string => $this->value($kind, $row['cells'], $column);
            $plan = match ($kind) {
                ImportKind::Families => $this->planFamily($get),
                ImportKind::Members => $this->planMember($get),
                ImportKind::Dues => $this->planDue($get),
            };

            // The same family / person / month twice in one file: the second is an error.
            if ($plan['errors'] === [] && isset($seen[$plan['key']])) {
                $plan['errors'][] = $this->say('Same as line :line.', ['line' => $seen[$plan['key']]]);
            }
            $seen[$plan['key']] ??= $row['line'];

            $plans[] = ['line' => $row['line'], ...$plan, 'action' => $plan['errors'] !== [] ? 'error' : $plan['action']];
        }

        return $plans;
    }

    /**
     * Columns the file must have but does not.
     *
     * @return list<string>
     */
    public function missingColumns(ImportKind $kind, CsvSheet $sheet): array
    {
        return array_values(array_filter($kind->required(), function (string $column) use ($kind, $sheet): bool {
            return array_intersect([$column, ...$kind->columns()[$column]], $sheet->header) === [];
        }));
    }

    /**
     * @param  list<array{line: int, action: string, key: string, errors: list<string>, notes: list<string>, data: array<string, mixed>}>  $plans
     * @return array{created: int, updated: int, unchanged: int, skipped: int, accounts: list<array{family_no: string, name: string, phone: string, password: string}>}
     */
    public function apply(ImportKind $kind, array $plans, bool $makeAccounts, User $by): array
    {
        return DB::transaction(function () use ($kind, $plans, $makeAccounts, $by): array {
            $summary = ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'skipped' => 0, 'accounts' => []];

            foreach ($plans as $plan) {
                match ($plan['action']) {
                    'error' => $summary['skipped']++,
                    'same' => $summary['unchanged']++,
                    'new' => $summary['created']++,
                    default => $summary['updated']++,
                };

                if ($plan['action'] === 'error') {
                    continue;
                }

                $account = match ($kind) {
                    ImportKind::Families => $this->saveFamily($plan['data'], $makeAccounts),
                    ImportKind::Members => $this->saveMember($plan['data']),
                    ImportKind::Dues => $this->saveDue($plan['data']),
                };

                if ($account !== null) {
                    $summary['accounts'][] = $account;
                }
            }

            activity('import')->causedBy($by)->event('imported')
                ->withProperties(['kind' => $kind->value, ...array_diff_key($summary, ['accounts' => 1]), 'accounts' => count($summary['accounts'])])
                ->log("Data import ({$kind->englishLabel()}): {$summary['created']} new, {$summary['updated']} updated, {$summary['skipped']} skipped");

            return $summary;
        });
    }

    // ── Families ────────────────────────────────────────────────────────────────────────────

    /**
     * @param  \Closure(string): string  $get
     * @return array{action: string, key: string, errors: list<string>, notes: list<string>, data: array<string, mixed>}
     */
    private function planFamily(\Closure $get): array
    {
        $errors = [];
        $notes = [];
        $no = Str::upper(trim($get('family_no')));
        $data = [
            'family_no' => $no,
            'head_name' => Str::limit(trim($get('head_name')), 255, ''),
            'head_name_bn' => $this->nullable($get('head_name_bn')),
            'address' => $this->nullable($get('address')),
            'area' => $this->nullable($get('area')),
            'area_bn' => $this->nullable($get('area_bn')),
        ];

        if ($no === '' || ! preg_match('/^[A-Z0-9][A-Z0-9\-\/]{0,19}$/', $no)) {
            $errors[] = $this->say('Family number missing or not valid (letters, digits and - only, e.g. MC-0104).');
        }
        if ($data['head_name'] === '') {
            $errors[] = $this->say('Name of the head of the family is missing.');
        }

        $data['phone'] = $this->phone($get('phone'), $errors);
        $data['email'] = $this->email($get('email'), $errors);
        $data['joined_on'] = $this->date($get('joined_on'), $errors, $this->say('Joined'));
        $data['status'] = $this->status($get('status'), $errors);

        $family = $no !== '' ? Family::query()->where('family_no', $no)->first() : null;
        $action = 'new';

        if ($family !== null) {
            $compare = ['head_name', 'head_name_bn', 'address', 'area', 'area_bn', 'phone', 'status', 'joined_on'];
            $changed = array_filter($compare, function (string $field) use ($family, $data): bool {
                $now = $family->getAttribute($field);
                $now = $now instanceof \BackedEnum ? $now->value : ($now instanceof \DateTimeInterface ? $now->format('Y-m-d') : $now);

                return $data[$field] !== null && (string) $now !== (string) $data[$field];
            });
            $action = $changed === [] ? 'same' : 'update';
            if ($changed !== []) {
                $notes[] = $this->say('Changes: :fields', ['fields' => implode(', ', $changed)]);
            }
        }

        if ($data['phone'] !== null && $errors === []) {
            $owner = User::query()->where('phone', $data['phone'])->first();
            if ($owner !== null && $owner->family_id !== $family?->id) {
                $notes[] = $this->say('This mobile number already signs in for :who; no new account for it.', ['who' => $owner->name]);
            }
        }

        return ['action' => $action, 'key' => 'family:'.$no, 'errors' => $errors, 'notes' => $notes, 'data' => $data];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{family_no: string, name: string, phone: string, password: string}|null
     */
    private function saveFamily(array $data, bool $makeAccount): ?array
    {
        // Blank cells never wipe what the app already has; a new family is active unless the file says otherwise.
        $values = array_filter(array_diff_key($data, ['family_no' => 1, 'email' => 1]), fn ($v): bool => $v !== null);
        $family = Family::query()->firstOrNew(['family_no' => $data['family_no']]);
        $family->fill($family->exists ? $values : $values + ['status' => FamilyStatus::Active->value])->save();

        if (! $family->members()->exists()) {
            Member::query()->create([
                'family_id' => $family->id, 'name' => $family->head_name, 'name_bn' => $family->head_name_bn,
                'relation' => 'Self', 'relation_bn' => 'নিজে', 'is_head' => true, 'phone' => $family->phone,
                'member_no' => $family->family_no.'-1',
            ]);
        }

        if (! $makeAccount || $data['phone'] === null
            || User::query()->where('family_id', $family->id)->exists()
            || User::query()->where('phone', $data['phone'])->exists()) {
            return null;
        }

        $email = is_string($data['email']) && ! User::query()->where('email', $data['email'])->exists()
            ? $data['email']
            : Str::lower((string) preg_replace('/[^A-Za-z0-9]+/', '-', $family->family_no)).'@members.invalid';
        $password = self::temporaryPassword();

        $user = User::query()->create([
            'name' => $family->head_name, 'email' => $email, 'phone' => $data['phone'],
            'password' => Hash::make($password), 'family_id' => $family->id, 'locale' => 'bn',
        ]);
        $user->assignRole(Role::Member->value);

        return ['family_no' => $family->family_no, 'name' => $family->head_name, 'phone' => (string) $data['phone'], 'password' => $password];
    }

    // ── Members ─────────────────────────────────────────────────────────────────────────────

    /**
     * @param  \Closure(string): string  $get
     * @return array{action: string, key: string, errors: list<string>, notes: list<string>, data: array<string, mixed>}
     */
    private function planMember(\Closure $get): array
    {
        $errors = [];
        $no = Str::upper(trim($get('family_no')));
        $family = $no !== '' ? Family::query()->where('family_no', $no)->first() : null;
        $name = Str::limit(trim($get('name')), 255, '');

        if ($family === null) {
            $errors[] = $this->say('No family :no. Import the families first.', ['no' => $no === '' ? '—' : $no]);
        }
        if ($name === '') {
            $errors[] = $this->say('Name is missing.');
        }

        // "B+", "b +ve", "B positive", "O Negative" → B+, B+, B+, O-
        $blood = Str::upper(str_replace(['positive', 'negative', 've', ' '], ['+', '-', '', ''], Str::lower($get('blood_group'))));
        if ($blood !== '' && ! in_array($blood, self::BLOOD_GROUPS, true)) {
            $errors[] = $this->say('Blood group :value is not one of A+, A-, B+, B-, AB+, AB-, O+, O-.', ['value' => $get('blood_group')]);
        }

        $memberNo = Str::upper(trim($get('member_no')));
        $data = [
            'family_id' => $family?->id,
            'family_no' => $no,
            'name' => $name,
            'name_bn' => $this->nullable($get('name_bn')),
            'relation' => $this->nullable($get('relation')),
            'relation_bn' => $this->nullable($get('relation_bn')),
            'dob' => $this->date($get('dob'), $errors, $this->say('Date of birth')),
            'phone' => $this->phone($get('phone'), $errors),
            'blood_group' => $blood !== '' ? $blood : null,
            'is_head' => in_array(Str::lower(trim($get('is_head'))), ['yes', 'y', '1', 'true', 'head', 'হ্যাঁ'], true),
            'member_no' => $memberNo !== '' ? $memberNo : null,
        ];

        $existing = $family === null ? null : Member::query()->where('family_id', $family->id)
            ->where(fn ($q) => $data['member_no'] !== null
                ? $q->where('member_no', $data['member_no'])
                : $q->whereRaw('lower(name) = ?', [Str::lower($name)]))
            ->first();

        if ($data['member_no'] !== null && $existing === null && Member::query()->where('member_no', $data['member_no'])->exists()) {
            $errors[] = $this->say('Member number :no belongs to another family.', ['no' => $data['member_no']]);
        }

        $action = 'new';
        if ($existing !== null) {
            $data['id'] = $existing->id;
            $changed = array_filter(['name_bn', 'relation', 'relation_bn', 'dob', 'phone', 'blood_group'], function (string $field) use ($existing, $data): bool {
                $now = $existing->getAttribute($field);
                $now = $now instanceof \DateTimeInterface ? $now->format('Y-m-d') : $now;

                return $data[$field] !== null && (string) $now !== (string) $data[$field];
            });
            $action = $changed === [] && (bool) $existing->is_head === $data['is_head'] ? 'same' : 'update';
        }

        return ['action' => $action, 'key' => 'member:'.$no.':'.Str::lower($name), 'errors' => $errors, 'notes' => [], 'data' => $data];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function saveMember(array $data): null
    {
        $values = array_filter(array_intersect_key($data, array_flip(['name', 'name_bn', 'relation', 'relation_bn', 'dob', 'phone', 'blood_group'])), fn ($v): bool => $v !== null);
        $values['is_head'] = $data['is_head'];

        if (isset($data['id'])) {
            Member::query()->whereKey($data['id'])->update($values);
        } else {
            Member::query()->create([
                ...$values,
                'family_id' => $data['family_id'],
                'member_no' => $data['member_no'] ?? $this->nextMemberNo((int) $data['family_id'], (string) $data['family_no']),
            ]);
        }

        // One head per family.
        if ($data['is_head']) {
            Member::query()->where('family_id', $data['family_id'])->whereRaw('lower(name) <> ?', [Str::lower((string) $data['name'])])->update(['is_head' => false]);
        }

        return null;
    }

    private function nextMemberNo(int $familyId, string $familyNo): string
    {
        $used = Member::query()->where('family_id', $familyId)->pluck('member_no')
            ->map(fn (?string $no): int => (int) Str::afterLast((string) $no, '-'))->max() ?? 0;

        for ($n = $used + 1; ; $n++) {
            $candidate = $familyNo.'-'.$n;
            if (! Member::query()->where('member_no', $candidate)->exists()) {
                return $candidate;
            }
        }
    }

    // ── Unpaid months ───────────────────────────────────────────────────────────────────────

    /**
     * @param  \Closure(string): string  $get
     * @return array{action: string, key: string, errors: list<string>, notes: list<string>, data: array<string, mixed>}
     */
    private function planDue(\Closure $get): array
    {
        $errors = [];
        $notes = [];
        $no = Str::upper(trim($get('family_no')));
        $family = $no !== '' ? Family::query()->where('family_no', $no)->first() : null;

        if ($family === null) {
            $errors[] = $this->say('No family :no. Import the families first.', ['no' => $no === '' ? '—' : $no]);
        }

        $month = $this->month($get('month'));
        if ($month === null) {
            $errors[] = $this->say('Month :value not understood: write 2026-04 or Apr 2026.', ['value' => $get('month')]);
        } elseif ($month->greaterThan(now()->startOfMonth())) {
            $errors[] = $this->say('Month :value is in the future.', ['value' => $get('month')]);
        }

        $amountText = str_replace([',', '₹', 'Rs', 'rs', ' '], '', $get('amount'));
        $amount = ctype_digit($amountText) ? (int) $amountText : 0;
        if ($amount < 1 || $amount > 100000) {
            $errors[] = $this->say('Amount :value must be whole rupees, more than 0.', ['value' => $get('amount')]);
        }

        $action = 'new';
        if ($errors === [] && $month !== null) {
            // No errors means the family was found.
            $due = Due::query()->where('family_id', $family->id)->whereDate('period', $month->toDateString())->first();
            if ($due !== null) {
                $action = 'same';
                $notes[] = $due->status === DueStatus::Due
                    ? $this->say('Already due in the app.')
                    : $this->say('Already :status in the app; left as it is.', ['status' => mb_strtolower($due->status->label())]);
            }
        }

        return [
            'action' => $action,
            'key' => 'due:'.$no.':'.($month?->format('Y-m') ?? $get('month')),
            'errors' => $errors,
            'notes' => $notes,
            'data' => ['family_id' => $family?->id, 'period' => $month?->toDateString(), 'amount' => $amount],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function saveDue(array $data): null
    {
        Due::query()->firstOrCreate(
            ['family_id' => $data['family_id'], 'period' => $data['period']],
            ['amount' => $data['amount'], 'status' => DueStatus::Due],
        );

        return null;
    }

    // ── Helpers ─────────────────────────────────────────────────────────────────────────────

    /**
     * @param  array<string, string>  $cells
     */
    private function value(ImportKind $kind, array $cells, string $column): string
    {
        foreach ([$column, ...($kind->columns()[$column] ?? [])] as $name) {
            if (array_key_exists($name, $cells)) {
                return trim($cells[$name]);
            }
        }

        return '';
    }

    private function nullable(string $value): ?string
    {
        $value = trim($value);

        return $value === '' ? null : Str::limit($value, 255, '');
    }

    /**
     * @param  list<string>  $errors
     */
    private function phone(string $value, array &$errors): ?string
    {
        if (trim($value) === '') {
            return null;
        }

        $phone = User::normalisePhone($value);
        if (! preg_match('/^[6-9]\d{9}$/', $phone)) {
            $errors[] = $this->say('Mobile number :value is not a 10-digit Indian mobile number.', ['value' => $value]);

            return null;
        }

        return $phone;
    }

    /**
     * @param  list<string>  $errors
     */
    private function email(string $value, array &$errors): ?string
    {
        $value = Str::lower(trim($value));
        if ($value === '') {
            return null;
        }
        if (filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
            $errors[] = $this->say('Email :value is not valid.', ['value' => $value]);

            return null;
        }

        return $value;
    }

    /**
     * @param  list<string>  $errors
     */
    private function date(string $value, array &$errors, string $what): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }

        foreach (['!Y-m-d', '!d/m/Y', '!d-m-Y', '!d.m.Y', '!j/n/Y', '!j-n-Y', '!d M Y', '!j M Y', '!d F Y', '!j F Y'] as $format) {
            try {
                $date = Carbon::createFromFormat($format, $value);
            } catch (\Throwable) {
                continue;
            }
            if ($date !== null && $date->format(ltrim($format, '!')) === $value && $date->year > 1900 && $date->lte(now())) {
                return $date->toDateString();
            }
        }

        $errors[] = $this->say(':what :value not understood: write 2019-04-01 or 01/04/2019 (day first).', ['what' => $what, 'value' => $value]);

        return null;
    }

    private function month(string $value): ?Carbon
    {
        $value = trim($value);
        foreach (['!Y-m', '!m/Y', '!m-Y', '!n/Y', '!n-Y', '!M Y', '!F Y', '!M-Y', '!F-Y', '!Y-m-d', '!d/m/Y'] as $format) {
            try {
                $date = Carbon::createFromFormat($format, $value);
            } catch (\Throwable) {
                continue;
            }
            if ($date !== null && $date->format(ltrim($format, '!')) === $value && $date->year > 2000) {
                return $date->startOfMonth();
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $errors
     */
    private function status(string $value, array &$errors): ?string
    {
        $value = Str::lower(trim($value));
        if ($value === '') {
            return null;
        }

        foreach (FamilyStatus::cases() as $status) {
            if ($value === $status->value || $value === Str::lower($status->englishLabel())) {
                return $status->value;
            }
        }

        $errors[] = $this->say('Status :value: use active, lapsed, left or pending.', ['value' => $value]);

        return null;
    }

    /**
     * A message in the page's language (always a string, for the row's error and note lists).
     *
     * @param  array<string, string|int>  $replace
     */
    private function say(string $key, array $replace = []): string
    {
        return (string) __($key, $replace);
    }

    /**
     * Easy to read out over the phone: no 0/O, 1/l/I.
     */
    public static function temporaryPassword(): string
    {
        $alphabet = 'abcdefghjkmnpqrstuvwxyz23456789';
        $out = '';
        for ($i = 0; $i < 10; $i++) {
            $out .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }

        return substr($out, 0, 5).'-'.substr($out, 5);
    }
}
