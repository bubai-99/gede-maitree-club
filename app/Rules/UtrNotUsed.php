<?php

namespace App\Rules;

use App\Payments\UtrRegistry;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * The UPI reference is not already counted in any book (see UtrRegistry).
 */
class UtrNotUsed implements ValidationRule
{
    /**
     * @param  bool  $includePayments  false where membership payments are already checked by
     *                                 their own unique index rule (ValidatesUtr)
     */
    public function __construct(private readonly bool $includePayments = true) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || $value === '') {
            return;
        }

        $where = UtrRegistry::usedIn($value, $this->includePayments);

        if ($where !== null) {
            $fail(__('This UPI reference is already counted on :where. One bank credit can be entered only once.', ['where' => __($where)]));
        }
    }
}
