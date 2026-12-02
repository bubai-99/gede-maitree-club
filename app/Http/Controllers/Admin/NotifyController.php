<?php

namespace App\Http\Controllers\Admin;

use App\Enums\FamilyStatus;
use App\Http\Controllers\Controller;
use App\Models\PushSubscription;
use App\Push\ClubNotifications;
use App\Push\WebPushSender;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Console → Send a notification: a short message to every member family's phones (those that
 * turned notifications on). Permission notifications.send (the Secretary). At most 5 an hour,
 * and every message is in the audit log.
 */
class NotifyController extends Controller
{
    /** Pages a message can open in the member app. */
    public const LINKS = [
        'member.home' => 'Home',
        'member.notices.index' => 'Notices',
        'member.events.index' => 'Events & passes',
        'member.meetings.index' => 'Meetings & minutes',
        'member.polls.index' => 'Voting',
        'member.pay' => 'Pay dues',
    ];

    public function create(): View
    {
        Gate::authorize('notifications.send');

        return view('admin.notify', [
            'configured' => WebPushSender::configured(),
            'devices' => PushSubscription::query()->whereHas('user.family', fn ($q) => $q->where('status', FamilyStatus::Active->value))->count(),
            'families' => PushSubscription::query()->join('users', 'users.id', '=', 'push_subscriptions.user_id')
                ->whereNotNull('users.family_id')->distinct()->count('users.family_id'),
        ]);
    }

    public function store(Request $request, ClubNotifications $notifications): RedirectResponse
    {
        Gate::authorize('notifications.send');
        abort_unless(WebPushSender::configured(), 404);

        $data = $request->validate([
            'title' => ['required', 'string', 'min:3', 'max:60'],
            'body' => ['required', 'string', 'min:3', 'max:160'],
            'link' => ['required', Rule::in(array_keys(self::LINKS))],
        ]);

        $key = 'notify-members';
        if (RateLimiter::tooManyAttempts($key, 5)) {
            return back()->withInput()->with('error', __('Five messages have gone out this hour. Try again later.'));
        }
        RateLimiter::hit($key, 3600);

        $notifications->announce($data['title'], $data['body'], route($data['link']));

        activity('notifications')->causedBy($request->user())->event('sent')
            ->withProperties($data)->log("Notification to members: {$data['title']}");

        return redirect()->route('admin.notify.create')->with('status', 'Sent. Phones with notifications on get it within a minute.');
    }
}
