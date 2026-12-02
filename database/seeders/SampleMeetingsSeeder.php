<?php

namespace Database\Seeders;

use App\Enums\MeetingKind;
use App\Meetings\MinuteBook;
use App\Models\Meeting;
use App\Models\Poll;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * SAMPLE meetings: the AGM coming up (with the open sample poll), a committee meeting held last
 * month with published minutes, and one held last week whose minutes are still a draft.
 */
class SampleMeetingsSeeder extends Seeder
{
    public function run(MinuteBook $book): void
    {
        $admin = User::query()->where('email', config('sample.admin_email'))->first();

        if ($admin === null || Meeting::query()->exists()) {
            return;
        }

        $committee = User::query()->where('is_committee', true)->orderBy('id')->limit(6)->pluck('id')->all();

        $agm = $book->schedule([
            'kind' => MeetingKind::Agm,
            'title' => 'Annual General Meeting 2026 · Sample',
            'title_bn' => 'বার্ষিক সাধারণ সভা ২০২৬ · নমুনা',
            'starts_at' => now()->addDays(12)->setTime(17, 0),
            'place' => 'Club room',
            'place_bn' => 'ক্লাব ঘর',
            'agenda' => "1. Secretary's report for the year\n2. Treasurer's accounts (Club, Catering and Nursery books)\n3. Durga Puja pandal theme (vote in the app)\n4. Election of the new committee\n5. Anything else, with the chair's leave",
            'agenda_bn' => "১. সম্পাদকের বার্ষিক প্রতিবেদন\n২. কোষাধ্যক্ষের হিসাব (ক্লাব, ক্যাটারিং ও নার্সারি খাতা)\n৩. দুর্গাপুজোর মণ্ডপ থিম (অ্যাপে ভোট)\n৪. নতুন কমিটি নির্বাচন\n৫. সভাপতির অনুমতিতে অন্যান্য",
        ], $admin);

        Poll::query()->whereNull('closed_at')->update(['meeting_id' => $agm->id]);

        $held = $book->schedule([
            'kind' => MeetingKind::Committee,
            'title' => 'Committee meeting — Saraswati Puja planning · Sample',
            'title_bn' => 'কমিটি সভা — সরস্বতী পূজার প্রস্তুতি · নমুনা',
            'starts_at' => now()->subDays(20)->setTime(18, 0),
            'place' => 'Club room',
            'place_bn' => 'ক্লাব ঘর',
            'agenda' => "1. Saraswati Puja budget\n2. Lane-wise chanda plan\n3. Volunteers for pandal and bhog",
            'open_to_members' => true,
        ], $admin);
        $book->writeMinutes($held, [
            'minutes' => "The puja in-charge presented the draft budget of ₹85,000. The treasurer said last year's chanda was ₹78,400.\n\n**Chanda:** five lanes, one volunteer each; receipts only from the CH book.\n\n**Bhog:** the catering team cooks; members pay nothing extra.",
            'minutes_bn' => "পূজা কমিটি ₹৮৫,০০০ খসড়া বাজেট পেশ করল। কোষাধ্যক্ষ জানালেন গত বছর চাঁদা উঠেছিল ₹৭৮,৪০০।\n\n**চাঁদা:** পাঁচটা গলি, প্রতি গলিতে একজন স্বেচ্ছাসেবক; রসিদ শুধু CH বই থেকে।\n\n**ভোগ:** ক্যাটারিং দল রাঁধবে; সদস্যদের আলাদা খরচ নেই।",
            'decisions' => ['Saraswati Puja budget passed at ₹85,000.', 'Chanda target ₹85,000 across five lanes.', 'Bhog cooked by the club catering team.'],
            'decisions_bn' => ['সরস্বতী পূজার বাজেট ₹৮৫,০০০ পাস হল।', 'পাঁচ গলি মিলিয়ে চাঁদার লক্ষ্য ₹৮৫,০০০।', 'ভোগ রাঁধবে ক্লাবের ক্যাটারিং দল।'],
            'attendees' => $committee,
            'members_present' => 4,
        ], $admin);
        $book->publish($held, $admin);

        $draft = $book->schedule([
            'kind' => MeetingKind::Committee,
            'title' => 'Committee meeting — accounts check · Sample',
            'starts_at' => now()->subDays(5)->setTime(19, 0),
            'place' => 'Club room',
            'agenda' => "1. Bank reconciliation\n2. Dues reminders",
        ], $admin);
        $book->writeMinutes($draft, [
            'minutes' => 'Bank statement matched up to last month. Nine families owe three months or more.',
            'minutes_bn' => null,
            'decisions' => ['Treasurer sends WhatsApp reminders this week.'],
            'decisions_bn' => [],
            'attendees' => array_slice($committee, 0, 3),
            'members_present' => null,
        ], $admin);
    }
}
