<?php

namespace App\Push;

use App\Contracts\PushSender;
use App\Models\PushSubscription;
use GuzzleHttp\Client;
use GuzzleHttp\Psr7\HttpFactory;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

/**
 * Web Push with VAPID keys (minishlink/web-push), through the browser's own push service
 * (Google, Mozilla, Apple). The message is encrypted for that browser; the push service never
 * sees what it says.
 */
class WebPushSender implements PushSender
{
    private ?WebPush $webPush = null;

    public static function configured(): bool
    {
        return filled(config('services.webpush.public_key')) && filled(config('services.webpush.private_key'));
    }

    public function send(PushSubscription $subscription, PushMessage $message): bool
    {
        $report = $this->client()->sendOneNotification(
            Subscription::create([
                'endpoint' => $subscription->endpoint,
                'publicKey' => $subscription->public_key,
                'authToken' => $subscription->auth_token,
                'contentEncoding' => $subscription->content_encoding,
            ]),
            $message->toJson(),
            // A topic replaces an undelivered message with the same tag while the phone is offline.
            ['TTL' => 86400, 'urgency' => 'normal', ...($message->tag !== null ? ['topic' => substr(hash('sha256', $message->tag), 0, 32)] : [])],
        );

        if ($report->isSuccess()) {
            return true;
        }

        if ($report->isSubscriptionExpired()) {
            return false;
        }

        Log::warning('Web push not delivered', ['subscription' => $subscription->id, 'reason' => $report->getReason()]);

        return true;
    }

    private function client(): WebPush
    {
        if ($this->webPush === null) {
            $factory = new HttpFactory;
            $this->webPush = new WebPush(
                ['VAPID' => [
                    'subject' => (string) config('services.webpush.subject'),
                    'publicKey' => (string) config('services.webpush.public_key'),
                    'privateKey' => (string) config('services.webpush.private_key'),
                ]],
                [],
                new Client(['timeout' => 10]),
                $factory,
                $factory,
            );
        }

        return $this->webPush;
    }
}
