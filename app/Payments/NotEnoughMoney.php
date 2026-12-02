<?php

namespace App\Payments;

use App\Exceptions\FriendlyException;

/**
 * Money was to leave the cash box or the bank of a book that does not hold that much. A
 * negative cash balance always means a missing joma or the wrong account, so it is stopped
 * when it is written instead of showing up later as "cash in hand −₹…".
 */
class NotEnoughMoney extends FriendlyException {}
