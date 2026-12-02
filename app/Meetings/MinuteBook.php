<?php

namespace App\Meetings;

use App\Enums\MeetingKind;
use App\Models\Meeting;
use App\Models\User;
use App\Push\ClubNotifications;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The secretary's minute book: schedule a meeting, write the minutes after it, publish them.
 *
 * - Minutes can be written once the meeting has started, never for a cancelled one.
 * - Published minutes are the record: they cannot be edited until reopened, and reopening
 *   is logged with a reason, so the audit log shows every change to what members were shown.
 */
class MinuteBook
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function schedule(array $data, User $by): Meeting
    {
        $meeting = Meeting::query()->create([...self::normalise($data), 'created_by' => $by->id]);

        activity('meetings')->performedOn($meeting)->causedBy($by)->event('created')
            ->log("Meeting scheduled: {$meeting->title}");

        app(ClubNotifications::class)->meetingCalled($meeting);

        return $meeting;
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws MeetingException
     */
    public function reschedule(Meeting $meeting, array $data, User $by): Meeting
    {
        if ($meeting->isCancelled()) {
            throw new MeetingException('This meeting was cancelled.');
        }
        if ($meeting->minutesPublished()) {
            throw new MeetingException('The minutes are published. Reopen them to change anything.');
        }

        $meeting->update(self::normalise($data));

        activity('meetings')->performedOn($meeting)->causedBy($by)->event('updated')
            ->withProperties(['changed' => array_keys($meeting->getChanges())])
            ->log("Meeting changed: {$meeting->title}");

        return $meeting;
    }

    /**
     * held_on (the date) follows starts_at, and the AGM is always open to members.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function normalise(array $data): array
    {
        if (isset($data['starts_at'])) {
            $data['held_on'] = Carbon::parse($data['starts_at'])->toDateString();
        }

        $kind = $data['kind'] ?? null;
        if ($kind === MeetingKind::Agm || $kind === MeetingKind::Agm->value) {
            $data['open_to_members'] = true;
        }

        return $data;
    }

    /**
     * @param  array{minutes: ?string, minutes_bn: ?string, decisions: list<string>, decisions_bn: list<string>, attendees: list<int>, members_present: ?int}  $data
     *
     * @throws MeetingException
     */
    public function writeMinutes(Meeting $meeting, array $data, User $by): Meeting
    {
        return DB::transaction(function () use ($meeting, $data, $by): Meeting {
            $locked = Meeting::query()->whereKey($meeting->id)->lockForUpdate()->firstOrFail();

            if ($locked->isCancelled()) {
                throw new MeetingException('This meeting was cancelled.');
            }
            if ($locked->starts_at !== null && $locked->starts_at->isFuture()) {
                throw new MeetingException('Minutes can be written once the meeting has started.');
            }
            if ($locked->minutesPublished()) {
                throw new MeetingException('The minutes are published. Reopen them to change anything.');
            }

            $locked->update($data);

            activity('meetings')->performedOn($locked)->causedBy($by)->event('minutes')
                ->log("Minutes saved: {$locked->title}");

            return $locked;
        });
    }

    /**
     * @throws MeetingException
     */
    public function publish(Meeting $meeting, User $by): void
    {
        DB::transaction(function () use ($meeting, $by): void {
            $locked = Meeting::query()->whereKey($meeting->id)->lockForUpdate()->firstOrFail();

            if (! $locked->hasMinutes()) {
                throw new MeetingException('Write the minutes before publishing them.');
            }
            if ($locked->minutesPublished()) {
                return;
            }

            $locked->forceFill(['minutes_published_at' => now(), 'minutes_published_by' => $by->id])->save();

            activity('meetings')->performedOn($locked)->causedBy($by)->event('published')
                ->log("Minutes published: {$locked->title}");

            app(ClubNotifications::class)->minutesPublished($locked);
        });
    }

    public function reopen(Meeting $meeting, User $by, string $reason): void
    {
        DB::transaction(function () use ($meeting, $by, $reason): void {
            $locked = Meeting::query()->whereKey($meeting->id)->lockForUpdate()->firstOrFail();

            if (! $locked->minutesPublished()) {
                return;
            }

            $locked->forceFill(['minutes_published_at' => null, 'minutes_published_by' => null])->save();

            activity('meetings')->performedOn($locked)->causedBy($by)->event('reopened')
                ->withProperties(['reason' => $reason, 'minutes' => $locked->minutes, 'decisions' => $locked->decisions])
                ->log("Minutes reopened: {$locked->title} ({$reason})");
        });
    }

    /**
     * @throws MeetingException
     */
    public function cancel(Meeting $meeting, User $by, string $reason): void
    {
        if ($meeting->isCancelled()) {
            return;
        }
        if ($meeting->hasMinutes()) {
            throw new MeetingException('This meeting has minutes, so it took place and cannot be cancelled.');
        }

        $meeting->forceFill(['cancelled_at' => now(), 'cancel_reason' => mb_substr($reason, 0, 200)])->save();

        activity('meetings')->performedOn($meeting)->causedBy($by)->event('cancelled')
            ->log("Meeting cancelled: {$meeting->title} ({$reason})");
    }
}
