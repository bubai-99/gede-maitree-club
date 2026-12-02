<?php

namespace App\Polls;

use App\Exceptions\FriendlyException;

/**
 * A vote could not be taken, or a poll could not be changed.
 */
class VoteException extends FriendlyException {}
