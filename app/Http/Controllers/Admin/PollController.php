<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Meeting;
use App\Models\Poll;
use App\Models\User;
use App\Polls\BallotBox;
use App\Polls\VoteException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Console → AGM voting: open a poll, watch the turnout, close it, read the result.
 * Everyone on the committee may look; opening and closing need polls.manage (the
 * Secretary). Nobody, here or in the database, can see which family chose what.
 */
class PollController extends Controller
{
    public function __construct(private readonly BallotBox $box) {}

    public function index(): View
    {
        Gate::authorize('console.view');

        $polls = Poll::query()->withCount('ballots')->orderByRaw('closed_at is not null')->orderByDesc('id')->paginate(20);

        return view('admin.polls.index', ['polls' => $polls, 'eligible' => $this->box->eligible()]);
    }

    public function create(): View
    {
        Gate::authorize('polls.manage');

        return view('admin.polls.create', [
            // Meetings a poll can belong to: not cancelled, from the last month onwards.
            'meetings' => Meeting::query()->whereNull('cancelled_at')->where('starts_at', '>=', now()->subMonth())->orderBy('starts_at')->get(),
            'meetingId' => request()->integer('meeting') ?: null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('polls.manage');

        $data = $request->validate([
            'question' => ['required', 'string', 'min:5', 'max:200'],
            'question_bn' => ['nullable', 'string', 'max:200'],
            'details' => ['nullable', 'string', 'max:2000'],
            'details_bn' => ['nullable', 'string', 'max:2000'],
            'options' => ['required', 'array', 'min:2', 'max:8'],
            'options.*.label' => ['nullable', 'string', 'max:80'],
            'options.*.label_bn' => ['nullable', 'string', 'max:80'],
            'opens_at' => ['nullable', 'date'],
            'closes_at' => ['required', 'date', 'after:now', 'after:opens_at'],
            'meeting_id' => ['nullable', 'integer', Rule::exists('meetings', 'id')->whereNull('cancelled_at')],
        ], [
            'closes_at.after' => __('Voting must close after it opens, and in the future.'),
        ]);

        $labels = array_filter(array_map(fn (array $o): string => mb_strtolower(trim((string) ($o['label'] ?? ''))), $data['options']));
        if (count($labels) !== count(array_unique($labels))) {
            return back()->withInput()->withErrors(['options' => __('Each choice must be different.')]);
        }

        try {
            $poll = $this->box->open(
                [
                    'question' => $data['question'],
                    'question_bn' => $data['question_bn'] ?? null,
                    'details' => $data['details'] ?? null,
                    'details_bn' => $data['details_bn'] ?? null,
                    'opens_at' => $data['opens_at'] ?? null,
                    'closes_at' => $data['closes_at'],
                    'meeting_id' => $data['meeting_id'] ?? null,
                ],
                array_map(fn (array $o): array => ['label' => (string) ($o['label'] ?? ''), 'label_bn' => $o['label_bn'] ?? null], $data['options']),
                $this->user($request),
            );
        } catch (VoteException $e) {
            return back()->withInput()->withErrors(['options' => $e->translated()]);
        }

        return redirect()->route('admin.polls.show', $poll)->with('status', 'Poll opened. Members see it in their app.');
    }

    public function show(Poll $poll): View
    {
        Gate::authorize('console.view');

        return view('admin.polls.show', [
            'poll' => $poll,
            'results' => $poll->results(),
            'turnout' => $this->box->turnout($poll),
        ]);
    }

    public function close(Request $request, Poll $poll): RedirectResponse
    {
        Gate::authorize('polls.manage');

        try {
            $this->box->close($poll, $this->user($request));
        } catch (VoteException $e) {
            return back()->with('error', $e->translated());
        }

        return back()->with('status', 'Voting closed. The result is now shown to members.');
    }

    public function destroy(Request $request, Poll $poll): RedirectResponse
    {
        Gate::authorize('polls.manage');

        if ($poll->ballots()->exists()) {
            return back()->with('error', __('Families have voted in this poll, so it is kept. Close it instead.'));
        }

        activity('polls')->performedOn($poll)->causedBy($request->user())->event('deleted')->log("Poll deleted before any vote: {$poll->question}");
        $poll->delete();

        return redirect()->route('admin.polls.index')->with('status', 'Poll deleted.');
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        assert($user instanceof User);

        return $user;
    }
}
