<?php

namespace App\Import;

use App\Enums\Concerns\HasLabels;

/**
 * What a CSV file holds, its columns (with the other names people give them), and the sample
 * rows of its template. Import families first, then members and old dues (they find the family
 * by its number).
 */
enum ImportKind: string
{
    use HasLabels;

    case Families = 'families';
    case Members = 'members';
    case Dues = 'dues';

    public function englishLabel(): string
    {
        return match ($this) {
            self::Families => 'Families',
            self::Members => 'Family members',
            self::Dues => 'Unpaid months (old dues)',
        };
    }

    /**
     * Column => other names it may have in a spreadsheet. Required columns first.
     *
     * @return array<string, list<string>>
     */
    public function columns(): array
    {
        return match ($this) {
            self::Families => [
                'family_no' => ['family_number', 'member_no', 'membership_no', 'no'],
                'head_name' => ['name', 'head', 'head_of_family', 'family_head'],
                'head_name_bn' => ['name_bn', 'bengali_name', 'নাম'],
                'phone' => ['mobile', 'mobile_no', 'phone_no', 'whatsapp'],
                'email' => ['e_mail', 'email_address'],
                'address' => ['house', 'full_address'],
                'area' => ['lane', 'para', 'locality'],
                'area_bn' => ['lane_bn'],
                'status' => ['membership'],
                'joined_on' => ['joined', 'member_since', 'date_joined'],
            ],
            self::Members => [
                'family_no' => ['family_number', 'membership_no'],
                'name' => ['member_name', 'full_name'],
                'name_bn' => ['bengali_name', 'নাম'],
                'relation' => ['relationship'],
                'relation_bn' => [],
                'dob' => ['date_of_birth', 'birth_date', 'birthday'],
                'phone' => ['mobile', 'mobile_no'],
                'blood_group' => ['blood'],
                'is_head' => ['head', 'head_of_family'],
                'member_no' => ['member_number', 'card_no'],
            ],
            self::Dues => [
                'family_no' => ['family_number', 'membership_no'],
                'month' => ['period', 'for_month'],
                'amount' => ['due', 'amount_rs', 'rs', 'subscription'],
            ],
        };
    }

    /**
     * @return list<string>
     */
    public function required(): array
    {
        return match ($this) {
            self::Families => ['family_no', 'head_name'],
            self::Members => ['family_no', 'name'],
            self::Dues => ['family_no', 'month', 'amount'],
        };
    }

    /**
     * The downloadable template: header and two SAMPLE rows.
     *
     * @return list<list<string>>
     */
    public function template(): array
    {
        return match ($this) {
            self::Families => [
                array_keys($this->columns()),
                ['MC-0201', 'Sample Head One', '', '9830000001', '', '12 School Road', 'School Road', '', 'active', '2019-04-01'],
                ['MC-0202', 'Sample Head Two', '', '9830000002', 'sample2@example.org', '4 Pukur Par', 'Pukur Par', '', 'active', '01/06/2021'],
            ],
            self::Members => [
                array_keys($this->columns()),
                ['MC-0201', 'Sample Head One', '', 'Self', '', '1975-08-15', '9830000001', 'B+', 'yes', ''],
                ['MC-0201', 'Sample Child', '', 'Son', '', '2010-01-26', '', 'O+', 'no', ''],
            ],
            self::Dues => [
                array_keys($this->columns()),
                ['MC-0201', '2026-10', '100'],
                ['MC-0201', 'Nov 2026', '100'],
            ],
        };
    }
}
