<?php

namespace Tests;

use App\Enums\BookCode;
use App\Enums\LedgerAccount;
use App\Enums\LedgerHead;
use App\Enums\LedgerType;
use App\Models\Book;
use App\Models\LedgerEntry;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Put money in a book before a test spends it: khoroch cannot take a book's cash or bank
     * below zero (see Khata::ensureFunds).
     */
    protected function openingJoma(BookCode $code, LedgerAccount $account, int $amount): LedgerEntry
    {
        return LedgerEntry::query()->create([
            'book_id' => Book::forCode($code)->id,
            'entry_date' => now()->subDays(10)->toDateString(),
            'type' => LedgerType::Income,
            'account' => $account,
            'head' => LedgerHead::OtherIncome,
            'amount' => $amount,
            'note' => 'Opening balance · Sample',
        ]);
    }
}
