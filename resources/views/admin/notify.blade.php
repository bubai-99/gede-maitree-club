<x-layouts.admin :title="__('Send a notification')">
    <h1 class="font-display text-[2rem] leading-tight">{{ __('Send a notification') }}</h1>
    <p class="mt-1 text-ink-2 max-w-2xl">{{ __('A short message to every member family that turned notifications on. For anything long, publish a notice: members are told about it automatically.') }}</p>

    @unless ($configured)
        <div class="mt-5 max-w-2xl rounded-lg border-2 border-marigold bg-marigold-wash/60 p-4 text-[15px]">
            {{ __('Web push is not set up yet: run php artisan push:keys and put the keys in .env.') }}
        </div>
    @else
        <p class="mt-4 text-sm text-ink-2">{{ __(':families families on :devices phones and browsers have notifications on.', ['families' => digits($families), 'devices' => digits($devices)]) }}</p>

        <form method="POST" action="{{ route('admin.notify.store') }}" class="mt-4 max-w-xl paper-card p-5 sm:p-6 space-y-5"
            x-data="{ title: @js(old('title', '')), body: @js(old('body', '')) }">
            @csrf
            <x-field name="title" :label="__('Title')" required maxlength="60" x-model="title" placeholder="Durga Puja: bhog timings changed" />
            <x-field name="body" :label="__('Message')" textarea rows="3" required maxlength="160" x-model="body" :hint="__('Up to 160 letters. Write it in the language most members read.')" />
            <div>
                <label for="f-link" class="label">{{ __('Opens') }}</label>
                <select id="f-link" name="link" class="field max-w-xs">
                    @foreach (\App\Http\Controllers\Admin\NotifyController::LINKS as $route => $label)
                        <option value="{{ $route }}" @selected(old('link', 'member.home') === $route)>{{ __($label) }}</option>
                    @endforeach
                </select>
            </div>

            <div class="rounded-lg bg-ink text-paper p-4 max-w-sm" aria-hidden="true">
                <p class="text-[12px] opacity-70">{{ __('Gede Maitree Club') }}</p>
                <p class="font-semibold" x-text="title || '…'"></p>
                <p class="text-sm opacity-90" x-text="body || '…'"></p>
            </div>

            <button class="btn btn-primary"><x-icon name="bell-ring" />{{ __('Send to members') }}</button>
        </form>
    @endunless
</x-layouts.admin>
