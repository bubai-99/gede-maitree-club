<?php

namespace App\Push;

use App\Enums\EnquiryKind;
use App\Models\Enquiry;
use App\Models\Meeting;
use App\Models\Notice;
use App\Models\Payment;
use App\Models\Poll;

/**
 * What the club sends as a notification, and to whom. Texts are translation keys, built in each
 * recipient's language by Notifier. Nothing here waits for the push to be delivered.
 *
 * Members: a notice published, a vote opening, a meeting called, minutes published, their own
 * payment confirmed or not found. Committee: a UPI payment waiting (fees.manage), a new enquiry
 * (whoever handles that kind). The Secretary can also send a message to all members.
 */
class ClubNotifications
{
    public function __construct(private readonly Notifier $notifier) {}

    public function noticePublished(Notice $notice): void
    {
        $this->notifier->members(fn () => new PushMessage(
            __('New notice'),
            (string) $notice->tr('title'),
            route('member.notices.show', $notice),
            'notice-'.$notice->id,
        ));
    }

    public function pollOpened(Poll $poll): void
    {
        $this->notifier->members(fn () => new PushMessage(
            __('Your family’s vote is waiting'),
            (string) $poll->tr('question'),
            route('member.polls.show', $poll),
            'poll-'.$poll->id,
        ));
    }

    public function meetingCalled(Meeting $meeting): void
    {
        if (! $meeting->open_to_members || ! $meeting->isUpcoming()) {
            return;
        }

        $this->notifier->members(fn () => new PushMessage(
            $meeting->kind->label().' · '.local_date($meeting->starts_at, 'D j M, g:i a'),
            (string) $meeting->tr('title'),
            route('member.meetings.show', $meeting),
            'meeting-'.$meeting->id,
        ));
    }

    public function minutesPublished(Meeting $meeting): void
    {
        if (! $meeting->open_to_members) {
            return;
        }

        $this->notifier->members(fn () => new PushMessage(
            __('Minutes published'),
            (string) $meeting->tr('title'),
            route('member.meetings.show', $meeting),
            'meeting-'.$meeting->id,
        ));
    }

    public function paymentConfirmed(Payment $payment): void
    {
        $this->notifier->family($payment->family, fn () => new PushMessage(
            __('Payment received'),
            __(':amount received, receipt :receipt. Thank you.', ['amount' => rupees($payment->amount), 'receipt' => (string) $payment->receipt_no]),
            route('member.receipts.show', $payment),
            'payment-'.$payment->id,
        ));
    }

    public function paymentRejected(Payment $payment): void
    {
        $this->notifier->family($payment->family, fn () => new PushMessage(
            __('UPI payment not found'),
            __('The treasurer could not find :amount in the bank. Open the app to see why and pay again.', ['amount' => rupees($payment->amount)]),
            route('member.dues'),
            'payment-'.$payment->id,
        ));
    }

    public function upiWaiting(Payment $payment): void
    {
        $this->notifier->committeeWho('fees.manage', fn () => new PushMessage(
            __('UPI payment to confirm'),
            __(':amount from :family, UTR :utr', ['amount' => rupees($payment->amount), 'family' => $payment->family->family_no, 'utr' => (string) $payment->upi_ref]),
            route('admin.payments.index'),
            'upi-'.$payment->id,
        ));
    }

    public function enquiryReceived(Enquiry $enquiry): void
    {
        if ($enquiry->kind === EnquiryKind::News) {
            return;
        }

        $this->notifier->committeeWho($enquiry->kind->ability(), fn () => new PushMessage(
            __('New enquiry').' · '.$enquiry->kind->label(),
            $enquiry->name,
            route('admin.enquiries.show', $enquiry),
            'enquiry-'.$enquiry->id,
        ));
    }

    public function announce(string $title, string $body, string $url): void
    {
        $this->notifier->members(fn () => new PushMessage($title, $body, $url, 'announce-'.now()->timestamp));
    }
}
