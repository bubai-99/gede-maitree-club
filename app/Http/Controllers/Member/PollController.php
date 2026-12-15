<?php

namespace App\Http\Controllers\Member;

use App\Http\Controllers\Controller;
use App\Models\Poll;
use App\Models\PollBallot;
use App\Models\User;
use App\Polls\BallotBox;
use App\Polls\VoteException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Member app → Voting: open polls to vote in, and the results of closed ones.
 * One vote per family; the choice is secret and cannot be changed.
 */
class PollController extends Controller
{
    public function __construct(private readonly BallotBox $box) {}

    public function index(Request $request): View
    {
        $user = $this->user($request);

        $polls = Poll::query()
            ->where(fn ($q) => $q->whereNull('opens_at')->orWhere('opens_at', '<=', now()))
            ->orderByDesc('id')
            ->limit(30)
            ->get();

        $voted = $user->family_id === null ? collect() : PollBallot::query()
            ->where('family_id', $user->family_id)->whereIn('poll_id', $polls->modelKeys())->pluck('poll_id')->flip();

        return view('member.polls.index', [
            'open' => $polls->filter(fn (Poll $p): bool => $p->isOpen())->values(),
            'closed' => $polls->filter(fn (Poll $p): bool => $p->hasEnded())->values(),
            'voted' => $voted,
        ]);
    }

    public function show(Request $request, Poll $poll): View
    {
        abort_unless($poll->hasStarted(), 404);
        $user = $this->user($request);

        return view('member.polls.show', [
            'poll' => $poll,
            'hasVoted' => $poll->ballots()->where('family_id', $user->family_id)->exists(),
            'results' => $poll->hasEnded() ? $poll->results() : null,
            'turnout' => $poll->hasEnded() ? $this->box->turnout($poll) : null,
        ]);
    }

    public function vote(Request $request, Poll $poll): RedirectResponse
    {
        $data = $request->validate(['choice' => ['required', 'string', 'max:40']], [
            'choice.required' => __('Choose one of the options.'),
        ]);

        try {
            $this->box->vote($poll, $this->user($request), $data['choice']);
        } catch (VoteException $e) {
            return back()->with('error', $e->translated());
        }

        return redirect()->route('member.polls.show', $poll)->with('status', 'Thank you. Your family’s vote is counted. It is secret: nobody can see what you chose.');
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        assert($user instanceof User);

        return $user;
    }
}
