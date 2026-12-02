<?php

use App\Payments\DueService;
use App\Payments\PaymentService;
use App\Support\MailCheck;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;
use Minishlink\WebPush\VAPID;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('dues:generate {--month= : Month as YYYY-MM (default: this month)}', function (DueService $dues): int {
    $option = $this->option('month');

    if (is_string($option) && $option !== '' && ! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $option)) {
        $this->error('Give the month as YYYY-MM, for example 2026-11.');

        return 1;
    }

    $month = (is_string($option) && $option !== '' ? Carbon::createFromFormat('!Y-m', $option) : null) ?? now()->startOfMonth();
    $added = $dues->generate($month);

    $this->info("Dues for {$month->format('F Y')}: {$added} families added (families that already had this month were skipped).");

    return 0;
})->purpose('Add the monthly due for every active family (safe to run more than once)');

Artisan::command('payments:expire {--minutes= : Minutes after which an unfinished checkout expires}', function (PaymentService $payments): int {
    $option = $this->option('minutes');
    $minutes = is_numeric($option) ? (int) $option : (int) config('services.razorpay.expire_after_minutes', 30);
    $expired = $payments->expireStale(max(5, $minutes));

    $this->info("{$expired} unfinished checkouts marked expired.");

    return 0;
})->purpose('Mark checkouts that were started but never paid as expired');

Artisan::command('push:keys', function (): int {
    $keys = VAPID::createVapidKeys();

    $this->info('Put these in .env (once; changing them later means everyone turns notifications on again):');
    $this->line('VAPID_PUBLIC_KEY='.$keys['publicKey']);
    $this->line('VAPID_PRIVATE_KEY='.$keys['privateKey']);
    $this->line('VAPID_SUBJECT=mailto:<the club\'s email>');

    return 0;
})->purpose('Make the VAPID key pair for web push notifications');

Artisan::command('mail:test {to : Email address to send the test to}', function (): int {
    $status = MailCheck::status();
    $this->line("Mailer: {$status['mailer']}".($status['host'] ? " ({$status['host']}:{$status['port']}, {$status['username']})" : '')." · from {$status['from']}");

    $error = MailCheck::send((string) $this->argument('to'));
    if ($error !== null) {
        $this->error("Not sent: {$error}");

        return 1;
    }

    $this->info($status['works_live'] ? 'Sent. Check the inbox and the spam folder.' : 'Written to the log only: set MAIL_MAILER=smtp to send real email.');

    return 0;
})->purpose('Send a test email to check the email settings');

Artisan::command('imports:clean', function (): int {
    // Uploaded spreadsheets and bank statements hold names, phones and money: one never
    // confirmed is deleted after a day.
    $disk = Storage::disk('local');
    $old = collect($disk->files('imports'))->filter(fn (string $path): bool => $disk->lastModified($path) < now()->subDay()->getTimestamp());
    $disk->delete($old->all());

    $this->info("{$old->count()} old uploads deleted.");

    return 0;
})->purpose('Delete uploaded import files that were never confirmed (older than a day)');

// Run by `php artisan schedule:run` every minute (cron) on the server.
Schedule::command('dues:generate')->monthlyOn(1, '06:00')->withoutOverlapping();
Schedule::command('payments:expire')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('imports:clean')->dailyAt('03:00');
