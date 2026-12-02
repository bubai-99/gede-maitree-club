<?php

namespace App\Contracts;

use App\Models\PushSubscription;
use App\Push\PushMessage;

/**
 * Delivers one notification to one browser. Returns false when the browser has gone for good
 * (unsubscribed or expired), so the subscription can be removed.
 */
interface PushSender
{
    public function send(PushSubscription $subscription, PushMessage $message): bool;
}
