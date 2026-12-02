<?php

namespace App\Policies;

use App\Enums\EnquiryKind;
use App\Models\Enquiry;
use App\Models\User;

/**
 * Messages from the website forms hold people's names and phone numbers, so each kind is
 * read and handled only by whoever deals with it (EnquiryKind::ability()): membership
 * applications by the treasurer, catering by the catering in-charge, volunteers by the puja
 * in-charge, chanda pledges by whoever manages chanda, the rest by the website editor.
 * The Admin sees everything (Gate::before).
 */
class EnquiryPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('console.view') && EnquiryKind::visibleTo($user) !== [];
    }

    public function view(User $user, Enquiry $enquiry): bool
    {
        return $user->can('console.view') && $user->can($enquiry->kind->ability());
    }

    public function update(User $user, Enquiry $enquiry): bool
    {
        return $this->view($user, $enquiry);
    }
}
