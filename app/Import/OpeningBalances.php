<?php

namespace App\Import;

use App\Enums\LedgerAccount;
use App\Enums\LedgerHead;
use App\Enums\LedgerType;
use App\Models\Book;
use App\Models\LedgerEntry;
use App\Models\User;
use App\Payments\PaymentException;
use Illuminate\Support\Facades\DB;

/**
 * What each book held in cash and in the bank on the day the club starts using the app: one
 * khata line per amount, head "Opening balance". It counts in cash in hand and bank (so real
 * khoroch can be written), but it is not income: reports and monthly totals leave it out.
 * Set once per book; to correct it, reverse the line in the khata and set it again.
 */
class OpeningBalances
{
    public function current(Book $book): ?LedgerEntry
    {
        return LedgerEntry::query()->where('book_id', $book->id)
            ->where('head', LedgerHead::OpeningBalance->value)
            ->whereNull('reverses_id')
            ->whereDoesntHave('reversal')
            ->orderBy('id')
            ->first();
    }

    /**
     * @throws PaymentException
     */
    public function set(Book $book, string $date, int $cash, int $bank, User $by): void
    {
        DB::transaction(function () use ($book, $date, $cash, $bank, $by): void {
            Book::query()->whereKey($book->id)->lockForUpdate()->first();

            if ($this->current($book) !== null) {
                throw new PaymentException('This book already has an opening balance. Reverse it in the khata to set it again.');
            }

            foreach ([[LedgerAccount::Cash, $cash], [LedgerAccount::Bank, $bank]] as [$account, $amount]) {
                if ($amount <= 0) {
                    continue;
                }

                LedgerEntry::query()->create([
                    'book_id' => $book->id,
                    'entry_date' => $date,
                    'type' => LedgerType::Income,
                    'account' => $account,
                    'head' => LedgerHead::OpeningBalance,
                    'amount' => $amount,
                    'note' => 'Opening balance',
                    'recorded_by' => $by->id,
                ]);
            }

            activity('khata')->causedBy($by)->event('opening')
                ->withProperties(['book' => $book->code->value, 'date' => $date, 'cash' => $cash, 'bank' => $bank])
                ->log("Opening balance for the {$book->code->englishLabel()}: cash ₹{$cash}, bank ₹{$bank} on {$date}");
        });
    }
}
