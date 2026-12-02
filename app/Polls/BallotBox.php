<?php

namespace App\Polls;

use App\Enums\FamilyStatus;
use App\Models\Family;
use App\Models\Poll;
use App\Models\PollBallot;
use App\Models\PollTally;
use App\Models\User;
use App\Push\ClubNotifications;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Secret-ballot voting, one vote per active member family.
 *
 * A vote writes two things in one transaction: a ballot (this family has voted, no choice)
 * and +1 on the option's tally (a count, no family). Nothing links the two, and a vote
 * cannot be changed once cast. The unique (poll, family) index stops a second vote even
 * when two phones of the same family press Vote at the same moment.
 */
class BallotBox
{
    /**
     * @param  array<string, mixed>  $data  question(_bn), details(_bn), opens_at, closes_at
     * @param  list<array{label: string, label_bn?: ?string}>  $options
     */
    public function open(array $data, array $options, User $by): Poll
    {
        $options = array_values(array_filter($options, fn (array $o): bool => trim($o['label']) !== ''));

        if (count($options) < 2) {
            throw new VoteException('A poll needs at least two choices.');
        }

        return DB::transaction(function () use ($data, $options, $by): Poll {
            $poll = Poll::query()->create([
                ...$data,
                'options' => array_map(fn (array $o, int $i): array => [
                    'key' => 'o'.($i + 1).'-'.Str::lower(Str::random(4)),
                    'label' => trim($o['label']),
                    'label_bn' => isset($o['label_bn']) && trim((string) $o['label_bn']) !== '' ? trim((string) $o['label_bn']) : null,
                ], $options, array_keys($options)),
                'created_by' => $by->id,
            ]);

            foreach ($poll->options as $option) {
                PollTally::query()->create(['poll_id' => $poll->id, 'choice' => $option['key'], 'votes' => 0]);
            }

            activity('polls')->performedOn($poll)->causedBy($by)->event('created')
                ->log("Poll opened: {$poll->question}");

            if ($poll->isOpen()) {
                app(ClubNotifications::class)->pollOpened($poll);
            }

            return $poll;
        });
    }

    /**
     * @throws VoteException
     */
    public function vote(Poll $poll, User $user, string $choice): void
    {
        $family = $user->family;

        if (! $family instanceof Family || $family->status !== FamilyStatus::Active) {
            throw new VoteException('Only active member families can vote. Ask the committee if your membership needs renewing.');
        }

        if (! in_array($choice, array_column($poll->options, 'key'), true)) {
            throw new VoteException('Choose one of the options.');
        }

        try {
            DB::transaction(function () use ($poll, $user, $family, $choice): void {
                $locked = Poll::query()->whereKey($poll->id)->lockForUpdate()->firstOrFail();

                if (! $locked->isOpen()) {
                    throw new VoteException($locked->hasStarted() ? 'Voting has closed.' : 'Voting has not started yet.');
                }

                if (PollBallot::query()->where('poll_id', $locked->id)->where('family_id', $family->id)->exists()) {
                    throw new VoteException('Your family has already voted.');
                }

                // No timestamps on the tally and no choice on the ballot: they cannot be matched.
                PollBallot::query()->create(['poll_id' => $locked->id, 'family_id' => $family->id, 'user_id' => $user->id]);
                PollTally::query()->where('poll_id', $locked->id)->where('choice', $choice)->increment('votes');
            });
        } catch (UniqueConstraintViolationException) {
            throw new VoteException('Your family has already voted.');
        }
    }

    public function close(Poll $poll, User $by): void
    {
        DB::transaction(function () use ($poll, $by): void {
            $locked = Poll::query()->whereKey($poll->id)->lockForUpdate()->firstOrFail();

            if ($locked->hasEnded()) {
                throw new VoteException('Voting has closed.');
            }

            $locked->forceFill(['closed_at' => now(), 'closed_by' => $by->id])->save();

            activity('polls')->performedOn($locked)->causedBy($by)->event('closed')
                ->withProperties(['ballots' => $locked->ballots()->count()])
                ->log("Poll closed: {$locked->question}");
        });
    }

    /**
     * Families who may vote: active members.
     */
    public function eligible(): int
    {
        return Family::query()->where('status', FamilyStatus::Active->value)->count();
    }

    /**
     * Families who may vote, and how many have.
     *
     * @return array{eligible: int, voted: int, percent: int}
     */
    public function turnout(Poll $poll): array
    {
        $eligible = $this->eligible();
        $voted = $poll->ballots()->count();

        return ['eligible' => $eligible, 'voted' => $voted, 'percent' => $eligible > 0 ? (int) round($voted * 100 / $eligible) : 0];
    }
}
