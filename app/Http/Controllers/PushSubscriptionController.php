<?php

namespace App\Http\Controllers;

use App\Models\PushSubscription;
use App\Models\User;
use App\Push\WebPushSender;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * "Turn on notifications" on a phone or browser: saves its push subscription for the person
 * signed in (member app and console alike). The same browser signed in by someone else is
 * moved to them, so a shared phone never gets the previous person's messages.
 */
class PushSubscriptionController extends Controller
{
    /**
     * The browsers' push services. The server sends to the endpoint, so any other address is
     * refused: a made-up endpoint must never make the server call a site of someone's choosing.
     */
    public const PUSH_HOSTS = [
        'fcm.googleapis.com',
        'android.googleapis.com',
        'updates.push.services.mozilla.com',
        'web.push.apple.com',
        '.push.apple.com',
        '.notify.windows.com',
        '.push.services.mozilla.com',
    ];

    public function store(Request $request): JsonResponse
    {
        abort_unless(WebPushSender::configured(), 404);

        $data = $request->validate([
            'endpoint' => ['required', 'string', 'max:1000', 'url:https'],
            'keys.p256dh' => ['required', 'string', 'max:200', 'regex:/^[A-Za-z0-9_\-=+\/]+$/'],
            'keys.auth' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9_\-=+\/]+$/'],
            'content_encoding' => ['nullable', 'in:aes128gcm,aesgcm'],
        ]);

        if (! self::isPushService($data['endpoint'])) {
            throw ValidationException::withMessages(['endpoint' => __('This browser\'s notification service is not supported.')]);
        }

        $user = $request->user();
        assert($user instanceof User);

        PushSubscription::query()->updateOrCreate(
            ['endpoint_hash' => PushSubscription::hashEndpoint($data['endpoint'])],
            [
                'user_id' => $user->id,
                'endpoint' => $data['endpoint'],
                'public_key' => $data['keys']['p256dh'],
                'auth_token' => $data['keys']['auth'],
                'content_encoding' => $data['content_encoding'] ?? 'aes128gcm',
                'device' => Str::limit((string) $request->userAgent(), 115, ''),
            ],
        );

        $request->session()->put(self::SESSION_KEY, PushSubscription::hashEndpoint($data['endpoint']));

        return response()->json(['on' => true]);
    }

    public const SESSION_KEY = 'push_endpoint';

    /**
     * Signing out: this browser stops getting the person's notifications (called before the
     * session is ended, by both sign-out actions).
     */
    public static function forgetThisBrowser(Request $request): void
    {
        $hash = $request->session()->get(self::SESSION_KEY);

        if (is_string($hash) && $request->user() !== null) {
            PushSubscription::query()->where('endpoint_hash', $hash)->where('user_id', $request->user()->id)->delete();
        }
    }

    public function destroy(Request $request): JsonResponse
    {
        $data = $request->validate(['endpoint' => ['required', 'string', 'max:1000']]);

        PushSubscription::query()
            ->where('endpoint_hash', PushSubscription::hashEndpoint($data['endpoint']))
            ->where('user_id', $request->user()?->id)
            ->delete();

        return response()->json(['on' => false]);
    }

    public static function isPushService(string $endpoint): bool
    {
        $host = strtolower((string) parse_url($endpoint, PHP_URL_HOST));

        foreach (self::PUSH_HOSTS as $allowed) {
            if ($host === $allowed || (str_starts_with($allowed, '.') && str_ends_with($host, $allowed))) {
                return true;
            }
        }

        return false;
    }
}
