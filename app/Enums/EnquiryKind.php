<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;
use App\Models\User;

enum EnquiryKind: string
{
    use HasLabels;

    case Contact = 'contact';
    case Join = 'join';
    case Catering = 'catering';
    case Volunteer = 'volunteer';
    case Photos = 'photos';
    case Chanda = 'chanda';
    case News = 'news';

    /**
     * The permission needed to read (and handle) this kind of message: names and phone numbers
     * go only to the people who deal with them. The Admin sees all (Gate::before).
     */
    public function ability(): string
    {
        return match ($this) {
            self::Join => 'members.manage',
            self::Catering => 'catering.manage',
            self::Volunteer => 'events.manage',
            self::Chanda => 'chanda.manage',
            self::Contact, self::Photos, self::News => 'website.edit',
        };
    }

    /**
     * The kinds this person may read.
     *
     * @return list<self>
     */
    public static function visibleTo(User $user): array
    {
        return array_values(array_filter(self::cases(), fn (self $kind): bool => $user->can($kind->ability())));
    }

    public function englishLabel(): string
    {
        return match ($this) {
            self::Contact => 'Contact',
            self::Join => 'Membership application',
            self::Catering => 'Catering enquiry',
            self::Volunteer => 'Volunteer',
            self::Photos => 'Photos',
            self::Chanda => 'Chanda pledge',
            self::News => 'Club letter sign-up',
        };
    }
}
