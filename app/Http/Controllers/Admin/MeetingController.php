<?php

namespace App\Http\Controllers\Admin;

use App\Enums\MeetingKind;
use App\Http\Controllers\Controller;
use App\Meetings\MeetingException;
use App\Meetings\MinuteBook;
use App\Models\Meeting;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Console → Meetings: schedule committee meetings and the AGM, write the minutes and decisions,
 * record who came, publish. Everyone on the committee reads; meetings.manage (the Secretary)
 * writes.
 */
class MeetingController extends Controller
{
    public function __construct(private readonly MinuteBook $book) {}

    public function index(): View
    {
        Gate::authorize('console.view');

        return view('admin.meetings.index', [
            'upcoming' => Meeting::query()->whereNull('cancelled_at')->where('starts_at', '>', now())->orderBy('starts_at')->get(),
            'past' => Meeting::query()->where(fn ($q) => $q->whereNotNull('cancelled_at')->orWhere('starts_at', '<=', now()))
                ->orderByDesc('starts_at')->paginate(20),
        ]);
    }

    public function create(): View
    {
        Gate::authorize('meetings.manage');

        return view('admin.meetings.form', ['meeting' => new Meeting(['kind' => MeetingKind::Committee])]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('meetings.manage');

        $meeting = $this->book->schedule($this->scheduleData($request), $this->user($request));

        return redirect()->route('admin.meetings.show', $meeting)->with('status', 'Meeting scheduled.');
    }

    public function show(Meeting $meeting): View
    {
        Gate::authorize('console.view');

        return view('admin.meetings.show', [
            'meeting' => $meeting,
            'present' => $meeting->presentCommittee(),
            'polls' => $meeting->polls()->withCount('ballots')->get(),
        ]);
    }

    public function edit(Meeting $meeting): View
    {
        Gate::authorize('meetings.manage');

        return view('admin.meetings.form', ['meeting' => $meeting]);
    }

    public function update(Request $request, Meeting $meeting): RedirectResponse
    {
        Gate::authorize('meetings.manage');

        return $this->attempt(fn () => $this->book->reschedule($meeting, $this->scheduleData($request, $meeting), $this->user($request)), $meeting, 'Meeting saved.');
    }

    public function minutes(Meeting $meeting): View
    {
        Gate::authorize('meetings.manage');

        return view('admin.meetings.minutes', [
            'meeting' => $meeting,
            'committee' => User::query()->where('is_committee', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function saveMinutes(Request $request, Meeting $meeting): RedirectResponse
    {
        Gate::authorize('meetings.manage');

        $data = $request->validate([
            'minutes' => ['nullable', 'string', 'max:20000'],
            'minutes_bn' => ['nullable', 'string', 'max:20000'],
            'decisions' => ['nullable', 'string', 'max:5000'],
            'decisions_bn' => ['nullable', 'string', 'max:5000'],
            'attendees' => ['nullable', 'array'],
            'attendees.*' => ['integer', Rule::exists('users', 'id')->where('is_committee', true)],
            'members_present' => ['nullable', 'integer', 'min:0', 'max:5000'],
        ]);

        $lines = fn (?string $text): array => array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $text) ?: []), fn (string $l): bool => $l !== ''));

        return $this->attempt(fn () => $this->book->writeMinutes($meeting, [
            'minutes' => $data['minutes'] ?? null,
            'minutes_bn' => $data['minutes_bn'] ?? null,
            'decisions' => $lines($data['decisions'] ?? null),
            'decisions_bn' => $lines($data['decisions_bn'] ?? null),
            'attendees' => array_values(array_unique(array_map('intval', $data['attendees'] ?? []))),
            'members_present' => isset($data['members_present']) ? (int) $data['members_present'] : null,
        ], $this->user($request)), $meeting, 'Minutes saved. Publish them when the committee has agreed them.');
    }

    public function publish(Request $request, Meeting $meeting): RedirectResponse
    {
        Gate::authorize('meetings.manage');

        return $this->attempt(fn () => $this->book->publish($meeting, $this->user($request)), $meeting,
            $meeting->open_to_members ? 'Minutes published. Members can read them in their app.' : 'Minutes published for the committee.');
    }

    public function reopen(Request $request, Meeting $meeting): RedirectResponse
    {
        Gate::authorize('meetings.manage');
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:200']]);

        $this->book->reopen($meeting, $this->user($request), $data['reason']);

        return redirect()->route('admin.meetings.minutes', $meeting)->with('status', 'Minutes reopened for changes. The published version is kept in the audit log.');
    }

    public function cancel(Request $request, Meeting $meeting): RedirectResponse
    {
        Gate::authorize('meetings.manage');
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:200']]);

        return $this->attempt(fn () => $this->book->cancel($meeting, $this->user($request), $data['reason']), $meeting, 'Meeting cancelled.');
    }

    /**
     * @return array<string, mixed>
     */
    private function scheduleData(Request $request, ?Meeting $meeting = null): array
    {
        $data = $request->validate([
            'kind' => ['required', Rule::enum(MeetingKind::class)],
            'title' => ['required', 'string', 'min:3', 'max:150'],
            'title_bn' => ['nullable', 'string', 'max:150'],
            'starts_at' => ['required', 'date', 'after:2014-01-01'],
            'place' => ['nullable', 'string', 'max:150'],
            'place_bn' => ['nullable', 'string', 'max:150'],
            'agenda' => ['nullable', 'string', 'max:10000'],
            'agenda_bn' => ['nullable', 'string', 'max:10000'],
            'open_to_members' => ['sometimes', 'boolean'],
        ]);

        return [...$data, 'open_to_members' => $request->boolean('open_to_members')];
    }

    private function attempt(callable $action, Meeting $meeting, string $status): RedirectResponse
    {
        try {
            $action();
        } catch (MeetingException $e) {
            return back()->withInput()->with('error', $e->translated());
        }

        return redirect()->route('admin.meetings.show', $meeting)->with('status', $status);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        assert($user instanceof User);

        return $user;
    }
}
