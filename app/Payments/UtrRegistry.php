<?php

namespace App\Payments;

use App\Enums\PaymentStatus;
use Illuminate\Support\Facades\DB;

/**
 * One bank credit is one UPI reference (UTR), and it may be counted in one book only.
 * Membership payments, chanda (and sponsors, which are written as chanda), catering payments
 * and nursery sales all keep the reference they were paid with; this looks across all of
 * them, so the same UTR cannot pay a family's dues and also stand as a chanda receipt.
 */
class UtrRegistry
{
    /**
     * Upper case, letters and digits only: "utr 4123-5678-9012" and "412356789012" are one.
     */
    public static function normalise(string $reference): string
    {
        return strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $reference));
    }

    /**
     * Where this reference is already counted, as an English translation key (null: nowhere).
     * Cancelled and rejected lines do not hold their reference.
     */
    public static function usedIn(string $reference, bool $includePayments = true): ?string
    {
        $ref = self::normalise($reference);

        if ($ref === '') {
            return null;
        }

        $match = fn (string $table) => DB::table($table)->whereRaw('upper(upi_ref) = ?', [$ref]);

        if ($includePayments && $match('payments')->whereIn('status', PaymentStatus::holdingUtr())->exists()) {
            return 'a membership payment';
        }

        if ($match('chanda_entries')->whereNull('cancelled_at')->exists()) {
            return 'a chanda receipt';
        }

        if ($match('catering_payments')->exists()) {
            return 'a catering payment';
        }

        if ($match('nursery_sales')->whereNull('cancelled_at')->exists()) {
            return 'a nursery sale';
        }

        return null;
    }
}
