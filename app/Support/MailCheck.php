<?php

namespace App\Support;

use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Is email set up, and does it work? Used by Console → Email and `php artisan mail:test`.
 * Never shows the password; a failed send gives a short reason.
 */
final class MailCheck
{
    /**
     * @return array{mailer: string, host: ?string, port: ?int, username: ?string, from: string, from_name: string, works_live: bool}
     */
    public static function status(): array
    {
        $mailer = (string) config('mail.default');
        $smtp = (array) config('mail.mailers.smtp', []);

        return [
            'mailer' => $mailer,
            'host' => $mailer === 'smtp' ? (is_string($smtp['host'] ?? null) ? $smtp['host'] : null) : null,
            'port' => $mailer === 'smtp' && is_numeric($smtp['port'] ?? null) ? (int) $smtp['port'] : null,
            'username' => $mailer === 'smtp' && is_string($smtp['username'] ?? null) ? $smtp['username'] : null,
            'from' => (string) config('mail.from.address'),
            'from_name' => (string) config('mail.from.name'),
            // "log" and "array" only write the email down; nothing reaches anyone.
            'works_live' => ! in_array($mailer, ['log', 'array'], true),
        ];
    }

    /**
     * Send a short test email now (not queued). Returns null when it was sent, or the reason it failed.
     */
    public static function send(string $to): ?string
    {
        try {
            Mail::raw(
                "This is a test email from the Gede Maitree Club app.\n\nIf you can read this, password-reset emails will reach members.\n\nএটি গেদে মৈত্রী ক্লাব অ্যাপের একটি পরীক্ষামূলক ইমেল।",
                fn ($message) => $message->to($to)->subject('Gede Maitree Club: test email'),
            );
        } catch (\Throwable $e) {
            // Server messages can be long; never echo anything that looks like a password.
            return Str::limit(preg_replace('/(password|pass|pwd)=\S+/i', '$1=***', $e->getMessage()) ?? '', 300);
        }

        return null;
    }
}
