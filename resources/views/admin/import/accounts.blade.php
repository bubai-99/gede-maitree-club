<x-layouts.admin :title="__('New sign-in accounts')">
    <div data-no-print>
        <h1 class="font-display text-[2rem] leading-tight">{{ __('New sign-in accounts') }}</h1>
        <div class="mt-3 max-w-3xl rounded-lg border-2 border-marigold bg-marigold-wash/60 p-4 text-[15px]">
            <p class="font-semibold">{{ __('Print these slips now: the passwords are shown only this once.') }}</p>
            <p class="mt-1 text-ink-2">{{ __('Hand each slip to the family in person, not in a group chat, and ask them to change the password after signing in (Family & profile → Change password). Leaving or reloading this page forgets the passwords.') }}</p>
        </div>
        <button type="button" onclick="window.print()" class="mt-4 btn btn-primary"><x-icon name="printer" />{{ __('Print slips') }}</button>
    </div>

    <div class="mt-6 grid sm:grid-cols-2 lg:grid-cols-3 gap-3 print:grid-cols-2">
        @foreach ($accounts as $account)
            <div class="rounded-lg border-2 border-dashed border-ink-3 p-4 break-inside-avoid">
                <p class="text-[12px] uppercase tracking-wide text-ink-3">{{ __('Gede Maitree Club · member app') }}</p>
                <p class="mt-1 font-semibold">{{ $account['name'] }} · <span class="num">{{ $account['family_no'] }}</span></p>
                <p class="mt-2 text-[14px]">{{ __('Open') }} <span class="font-semibold">{{ route('member.login') }}</span></p>
                <p class="text-[14px]">{{ __('Mobile number') }}: <span class="num font-semibold">{{ $account['phone'] }}</span></p>
                <p class="text-[14px]">{{ __('Password') }}: <span class="num font-semibold text-[16px] tracking-wider">{{ $account['password'] }}</span></p>
            </div>
        @endforeach
    </div>
</x-layouts.admin>
