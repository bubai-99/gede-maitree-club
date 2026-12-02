{{-- Notifications on this phone or browser (resources/js/push.js). Hidden until VAPID keys are set. --}}
@if (\App\Push\WebPushSender::configured())
    <section {{ $attributes->merge(['class' => 'rounded-lg border border-rule bg-card p-4']) }}
        x-data="pushToggle({ key: @js(config('services.webpush.public_key')), subscribeUrl: @js(route('push.subscribe')), csrf: @js(csrf_token()) })" aria-labelledby="push-h">
        <div class="flex items-center gap-3">
            <span class="w-10 h-10 rounded-full bg-paper-2 grid place-items-center shrink-0"><x-icon name="bell-ring" class="w-5 h-5" /></span>
            <div class="min-w-0 flex-1">
                <h2 id="push-h" class="font-semibold">{{ __('Notifications on this phone') }}</h2>
                <p class="text-sm text-ink-2" x-show="supported && permission !== 'denied'">{{ $slot->isEmpty() ? __('Notices, votes, meetings and receipts, as they happen.') : $slot }}</p>
                <p class="text-sm text-ink-2" x-show="!supported && needsInstall" x-cloak>{{ __('On iPhone: add the app to the home screen (Share → Add to Home Screen), open it from there, then turn this on.') }}</p>
                <p class="text-sm text-ink-2" x-show="!supported && !needsInstall" x-cloak>{{ __('This browser cannot show notifications.') }}</p>
                <p class="text-sm text-sindoor-deep" x-show="permission === 'denied'" x-cloak>{{ __('Notifications are blocked for this site. Allow them in the browser’s site settings, then try again.') }}</p>
                <p class="text-sm text-sindoor-deep" x-show="failed" x-cloak role="alert">{{ __('That did not work. Check the connection and try again.') }}</p>
            </div>
            <button type="button" role="switch" :aria-checked="on.toString()" @click="toggle()" :disabled="!supported || busy || permission === 'denied'"
                class="relative w-12 h-7 rounded-full shrink-0 transition-colors disabled:opacity-40" :class="on ? 'bg-tulsi' : 'bg-ink-3'"
                aria-label="{{ __('Notifications on this phone') }}">
                <span class="absolute top-0.5 left-0.5 w-6 h-6 rounded-full bg-white shadow transition-transform" :class="on ? 'translate-x-5' : ''"></span>
            </button>
        </div>
    </section>
@endif
