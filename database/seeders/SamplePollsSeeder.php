<?php

namespace Database\Seeders;

use App\Enums\FamilyStatus;
use App\Models\Family;
use App\Models\Poll;
use App\Models\PollBallot;
use App\Models\PollTally;
use App\Models\User;
use App\Polls\BallotBox;
use Illuminate\Database\Seeder;

/**
 * SAMPLE AGM voting: one poll open now (the sample member family has not voted) and one
 * closed last year with a result.
 */
class SamplePollsSeeder extends Seeder
{
    public function run(BallotBox $box): void
    {
        $admin = User::query()->where('email', config('sample.admin_email'))->first();

        if ($admin === null || Poll::query()->exists()) {
            return;
        }

        $box->open([
            'question' => 'Durga Puja this year: which pandal theme? · Sample',
            'question_bn' => 'এ বছরের দুর্গাপুজো: কোন মণ্ডপ থিম? · নমুনা',
            'details' => 'The theme committee shortlisted three ideas. Budget is the same for all three.',
            'details_bn' => 'থিম কমিটি তিনটে ভাবনা বেছেছে। তিনটেরই বাজেট এক।',
            'closes_at' => now()->addDays(10)->setTime(20, 0),
        ], [
            ['label' => 'Bengal terracotta temple', 'label_bn' => 'বাংলার টেরাকোটা মন্দির'],
            ['label' => 'Save the Ganga', 'label_bn' => 'গঙ্গা বাঁচাও'],
            ['label' => 'Traditional (sabeki)', 'label_bn' => 'সাবেকি'],
        ], $admin);

        $closed = $box->open([
            'question' => 'Raise the monthly subscription from ₹100 to ₹120? · Sample',
            'question_bn' => 'মাসিক চাঁদা ₹১০০ থেকে ₹১২০ করা হবে? · নমুনা',
            'opens_at' => now()->subYear()->subDays(7),
            'closes_at' => now()->addDay(),
        ], [
            ['label' => 'Yes', 'label_bn' => 'হ্যাঁ'],
            ['label' => 'No', 'label_bn' => 'না'],
        ], $admin);

        // A past result: ballots from most active families except the sample member's.
        $member = User::query()->where('email', config('sample.member_email'))->value('family_id');
        $families = Family::query()->where('status', FamilyStatus::Active->value)->whereKeyNot($member ?? 0)->pluck('id');
        $voters = $families->take((int) ceil($families->count() * 0.7));

        foreach ($voters as $familyId) {
            PollBallot::query()->create(['poll_id' => $closed->id, 'family_id' => $familyId]);
        }

        $yes = (int) round($voters->count() * 0.64);
        PollTally::query()->where('poll_id', $closed->id)->where('choice', $closed->options[0]['key'])->update(['votes' => $yes]);
        PollTally::query()->where('poll_id', $closed->id)->where('choice', $closed->options[1]['key'])->update(['votes' => $voters->count() - $yes]);

        $closed->forceFill(['closes_at' => now()->subYear(), 'closed_at' => now()->subYear(), 'closed_by' => $admin->id])->save();
    }
}
