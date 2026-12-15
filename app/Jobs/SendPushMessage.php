<?php

namespace App\Jobs;

use App\Contracts\PushSender;
use App\Models\PushSubscription;
use App\Push\PushMessage;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Sends one notification to the given people's browsers, in the background (queue), and
 * removes browsers that have unsubscribed or expired.
 */
class SendPushMessage implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * @param  list<int>  $userIds
     */
    public function __construct(public array $userIds, public PushMessage $message) {}

    public function handle(PushSender $sender): void
    {
        PushSubscription::query()->whereIn('user_id', $this->userIds)->orderBy('id')
            ->each(function (PushSubscription $subscription) use ($sender): void {
                if ($sender->send($subscription, $this->message)) {
                    $subscription->forceFill(['last_sent_at' => now()])->saveQuietly();
                } else {
                    $subscription->delete();
                }
            });
    }
}
