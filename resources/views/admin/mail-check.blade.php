<x-layouts.admin :title="__('Email')">
    <h1 class="font-display text-[2rem] leading-tight">{{ __('Email') }}</h1>
    <p class="mt-1 text-ink-2 max-w-2xl">{{ __('Password-reset links go out by email. The settings are in the server’s .env file; here you can see which one is in use and send yourself a test.') }}</p>

    <div class="mt-6 grid gap-6 lg:grid-cols-2 items-start max-w-5xl">
        <section class="paper-card p-5 sm:p-6" aria-labelledby="now-h">
            <h2 id="now-h" class="font-display text-xl">{{ __('Now in use') }}</h2>
            @if ($status['works_live'])
                <p class="mt-2 chip bg-tulsi-wash text-tulsi">{{ __('Sending real email') }}</p>
            @else
                <p class="mt-2 chip bg-marigold-wash text-turmeric">{{ __('Not sending: emails are only written to the log') }}</p>
            @endif
            <dl class="mt-4 grid grid-cols-[auto_1fr] gap-x-4 gap-y-1.5 text-[15px]">
                <dt class="text-ink-3">{{ __('Way') }}</dt><dd class="num">{{ $status['mailer'] }}</dd>
                @if ($status['host'])
                    <dt class="text-ink-3">{{ __('Server') }}</dt><dd class="num">{{ $status['host'] }}:{{ $status['port'] }}</dd>
                    <dt class="text-ink-3">{{ __('Account') }}</dt><dd class="num">{{ $status['username'] ?? '—' }}</dd>
                @endif
                <dt class="text-ink-3">{{ __('From') }}</dt><dd>{{ $status['from_name'] }} &lt;{{ $status['from'] }}&gt;</dd>
            </dl>

            @unless ($status['works_live'])
                <div class="mt-5 rounded-lg bg-paper-2 p-4 text-[15px]">
                    <p class="font-semibold">{{ __('To send with the club’s Gmail') }}</p>
                    <ol class="mt-2 list-decimal pl-5 space-y-1 text-ink-2">
                        <li>{{ __('Turn on 2-Step Verification in the Google account.') }}</li>
                        <li>{{ __('Make an app password at myaccount.google.com/apppasswords.') }}</li>
                        <li>{{ __('Put these in the server’s .env, then reload this page:') }}</li>
                    </ol>
                    <pre class="mt-2 text-[13px] leading-relaxed overflow-x-auto bg-card rounded p-3 num">MAIL_MAILER=smtp
MAIL_HOST=smtp.gmail.com
MAIL_PORT=587
MAIL_USERNAME=club@gmail.com
MAIL_PASSWORD=(the app password)
MAIL_FROM_ADDRESS=club@gmail.com</pre>
                    <p class="mt-2 text-sm text-ink-3">{{ __('Then run php artisan config:cache on the server.') }}</p>
                </div>
            @endunless
        </section>

        <form method="POST" action="{{ route('admin.mail.send') }}" class="paper-card p-5 sm:p-6 space-y-4">
            @csrf
            <h2 class="font-display text-xl">{{ __('Send a test email') }}</h2>
            <x-field name="to" type="email" :label="__('To')" :value="$email" required />
            <button class="btn btn-primary"><x-icon name="send" />{{ __('Send test') }}</button>
        </form>
    </div>
</x-layouts.admin>
