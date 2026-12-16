<?php

use App\Enums\Role;
use App\Models\User;
use App\Payments\DueService;
use App\Payments\PaymentService;
use App\Support\MailCheck;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Minishlink\WebPush\VAPID;
use Spatie\Permission\Models\Role as SpatieRole;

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

Artisan::command('push:keys {--write : Put new keys into .env if it has none yet (used by the server deploy), never replacing existing ones}', function (): int {
    if ($this->option('write')) {
        $path = app()->environmentFilePath();
        $env = is_file($path) ? (string) file_get_contents($path) : '';

        if (preg_match('/^VAPID_PUBLIC_KEY=\S+/m', $env) && preg_match('/^VAPID_PRIVATE_KEY=\S+/m', $env)) {
            $this->info('.env already has VAPID keys: left as they are.');

            return 0;
        }

        $keys = VAPID::createVapidKeys();
        foreach (['VAPID_PUBLIC_KEY' => $keys['publicKey'], 'VAPID_PRIVATE_KEY' => $keys['privateKey']] as $name => $value) {
            $line = "{$name}={$value}";
            $env = preg_match("/^{$name}=.*$/m", $env)
                ? (string) preg_replace("/^{$name}=.*$/m", $line, $env)
                : rtrim($env, "\n")."\n{$line}\n";
        }

        file_put_contents($path, $env);
        $this->info('New VAPID keys written to .env.');

        return 0;
    }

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

Artisan::command('admin:create
    {email : Email address the Admin signs in with}
    {--name= : Full name (asked for if left out)}
    {--phone= : 10-digit mobile number, to sign in with the phone too}
    {--reset-link : Email a link to set the password instead of typing one here (for a server without a terminal)}', function (): int {
    $email = Str::lower(trim((string) $this->argument('email')));
    $phone = $this->option('phone') !== null ? User::normalisePhone((string) $this->option('phone')) : null;

    if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $this->error('Give a valid email address.');

        return 1;
    }

    if ($phone !== null && strlen($phone) !== 10) {
        $this->error('Give the mobile number as 10 digits, for example 9830012345.');

        return 1;
    }

    if (! SpatieRole::query()->where('name', Role::Admin->value)->exists()) {
        $this->error('The roles are not set up yet. Run: php artisan db:seed --class=RoleSeeder --force');

        return 1;
    }

    $user = User::query()->where('email', $email)->first();

    if ($user !== null) {
        // Someone who already has an account (for example a member of a family) becomes the Admin too.
        $user->forceFill(['is_committee' => true, 'phone' => $phone ?? $user->phone])->save();
        $user->assignRole(Role::Admin->value);
        $this->info("{$user->name} ({$email}) is now an Admin. Their password is unchanged.");

        return 0;
    }

    if ($phone !== null && User::query()->where('phone', $phone)->exists()) {
        $this->error("Another account already uses the mobile number {$phone}.");

        return 1;
    }

    $name = trim((string) ($this->option('name') ?? $this->ask('Full name')));

    if ($name === '') {
        $this->error('Give the Admin\'s name with --name="..."');

        return 1;
    }

    if ($this->option('reset-link')) {
        $password = Str::password(32);
    } else {
        if (! $this->input->isInteractive()) {
            $this->error('No terminal to type a password in: add --reset-link to email a link instead.');

            return 1;
        }

        $password = (string) $this->secret('Password (at least 8 characters)');

        if (mb_strlen($password) < 8 || $password !== (string) $this->secret('The same password again')) {
            $this->error('The password must have at least 8 characters, typed the same both times.');

            return 1;
        }
    }

    $user = User::query()->create([
        'name' => $name,
        'email' => $email,
        'phone' => $phone,
        'password' => $password,
        'is_committee' => true,
    ]);
    $user->forceFill(['email_verified_at' => now()])->save();
    $user->assignRole(Role::Admin->value);

    if (! $this->option('reset-link')) {
        $this->info("Admin {$name} ({$email}) created. Sign in at ".route('admin.login'));

        return 0;
    }

    $status = Password::broker()->sendResetLink(['email' => $email]);

    if ($status !== Password::RESET_LINK_SENT) {
        $this->warn("Admin {$name} ({$email}) created, but the email with the link was not sent ({$status}). Check the email settings with mail:test, then use \"Forgot password\" on the sign-in page.");

        return 1;
    }

    $this->info("Admin {$name} ({$email}) created. An email with a link to set the password is on its way.");

    return 0;
})->purpose('Make the first Admin (Secretary) account on a new server, or make an existing account an Admin');

// Run by `php artisan schedule:run` every minute (cron) on the server.
Schedule::command('dues:generate')->monthlyOn(1, '06:00')->withoutOverlapping();
Schedule::command('payments:expire')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('imports:clean')->dailyAt('03:00');

// Shared hosting (cPanel) has no Supervisor to keep `queue:work` running: with QUEUE_IN_SCHEDULER=true
// the scheduler works through the queue every minute instead (notifications go out within a minute).
Schedule::command('queue:work --stop-when-empty --tries=3 --max-time=50')
    ->everyMinute()
    ->withoutOverlapping()
    ->when(fn (): bool => (bool) config('queue.in_scheduler'));
