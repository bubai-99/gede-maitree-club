<?php

namespace App\Support;

use App\Enums\NoticeAudience;
use App\Models\Meeting;
use App\Models\Notice;
use App\Models\Poll;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Str;

/**
 * "Send to the WhatsApp group" buttons: a wa.me link with the message written in, in Bengali
 * and English together (a club group reads both). WhatsApp opens on the phone, the committee
 * member picks the club group and presses send. Nothing is sent by the app, and it costs nothing.
 */
final class WhatsAppShare
{
    public static function link(string $text): string
    {
        return 'https://wa.me/?text='.rawurlencode($text);
    }

    public static function notice(Notice $notice): string
    {
        $url = $notice->audience === NoticeAudience::Public
            ? route('notices.show', $notice)
            : route('member.notices.show', $notice);

        return self::both(fn (): string => trim('*'.$notice->tr('title').'*'."\n".Str::limit(trim((string) $notice->tr('summary')), 300)))
            ."\n\n".$url;
    }

    public static function meeting(Meeting $meeting): string
    {
        return self::both(function () use ($meeting): string {
            $lines = [
                '*'.$meeting->kind->label().': '.$meeting->tr('title').'*',
                local_date($meeting->starts_at, 'l j F Y, g:i a').($meeting->tr('place') ? ' · '.$meeting->tr('place') : ''),
            ];
            $agenda = self::plain((string) $meeting->tr('agenda'));
            if ($agenda !== '') {
                $lines[] = __('Agenda').":\n".Str::limit($agenda, 500);
            }

            return implode("\n", $lines);
        })."\n\n".route('member.meetings.show', $meeting);
    }

    public static function minutes(Meeting $meeting): string
    {
        return self::both(function () use ($meeting): string {
            $lines = ['*'.__('Minutes').': '.$meeting->tr('title').'*', local_date($meeting->starts_at, 'j F Y')];
            $decisions = $meeting->decisionList();
            if ($decisions !== []) {
                $lines[] = __('Decisions').':';
                foreach ($decisions as $i => $decision) {
                    $lines[] = digits($i + 1).'. '.$decision;
                }
            }

            return implode("\n", $lines);
        })."\n\n".route('member.meetings.show', $meeting);
    }

    public static function poll(Poll $poll): string
    {
        return self::both(function () use ($poll): string {
            if (! $poll->hasEnded()) {
                return '*'.__('Voting is open').': '.$poll->tr('question').'*'
                    .($poll->closes_at ? "\n".__('closes :date', ['date' => local_date($poll->closes_at, 'j M, g:i a')]) : '')
                    ."\n".__('One vote per family, in the member app. Your vote is secret.');
            }

            $lines = ['*'.__('Result').': '.$poll->tr('question').'*'];
            foreach ($poll->results() as $row) {
                $lines[] = $row['label'].': '.digits($row['votes']).' ('.digits($row['percent']).'%)';
            }

            return implode("\n", $lines);
        })."\n\n".route('member.polls.show', $poll);
    }

    /**
     * The same block in Bengali, then English (once, when both read the same).
     *
     * @param  \Closure(): string  $block
     */
    private static function both(\Closure $block): string
    {
        $previous = App::getLocale();

        App::setLocale('bn');
        $bengali = $block();
        App::setLocale('en');
        $english = $block();
        App::setLocale($previous);

        return $bengali === $english ? $english : $bengali."\n\n".$english;
    }

    /**
     * Markdown to plain lines for a chat message.
     */
    private static function plain(string $markdown): string
    {
        $text = preg_replace(['/^#+\s*/m', '/\*\*(.+?)\*\*/', '/\[(.+?)\]\((.+?)\)/'], ['', '$1', '$1 $2'], $markdown) ?? $markdown;

        return trim($text);
    }
}
