<?php

namespace App\Http\Controllers\Member;

use App\Http\Controllers\Controller;
use App\Models\Meeting;
use Illuminate\View\View;

/**
 * Member app → Meetings: the AGM and meetings the committee opened to members. Upcoming ones
 * show the agenda; past ones show the minutes and decisions once published.
 */
class MeetingController extends Controller
{
    public function index(): View
    {
        return view('member.meetings.index', [
            'upcoming' => Meeting::query()->forMembers()->whereNull('cancelled_at')->where('starts_at', '>', now())->orderBy('starts_at')->get(),
            'past' => Meeting::query()->forMembers()->whereNotNull('minutes_published_at')->orderByDesc('starts_at')->limit(30)->get(),
        ]);
    }

    public function show(Meeting $meeting): View
    {
        abort_unless($meeting->open_to_members, 404);
        // Before it is held: the agenda. After: only once the minutes are published.
        abort_if(! $meeting->isUpcoming() && ! $meeting->minutesPublished() && ! $meeting->isCancelled(), 404);

        return view('member.meetings.show', [
            'meeting' => $meeting,
            'polls' => $meeting->polls()->where(fn ($q) => $q->whereNull('opens_at')->orWhere('opens_at', '<=', now()))->get(),
        ]);
    }
}
