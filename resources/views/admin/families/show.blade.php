{{-- One member's fields (add and edit forms). $m is the member or null; $bag the error bag name. --}}
@php
    $memberFields = function (?\App\Models\Member $m, string $bag) use ($errors) {
        $e = $errors->getBag($bag);
        $value = fn (string $field) => $e->any() ? old($field) : ($m?->{$field} instanceof \DateTimeInterface ? $m->{$field}->format('Y-m-d') : $m?->{$field});
        return compact('e', 'value');
    };
@endphp
<x-layouts.admin :title="$family->family_no.' · '.$family->head_name">
    <a href="{{ route('admin.families.index') }}" class="inline-flex items-center gap-1 h-9 text-sm font-semibold text-ink-2 hover:text-ink -ml-1"><x-icon name="arrow-left" class="w-4 h-4" />{{ __('Families') }}</a>

    @if ($slip)
        <div class="mt-3 max-w-2xl rounded-lg border-2 border-marigold bg-marigold-wash/60 p-4" role="status">
            <p class="font-semibold">{{ __('Temporary password: shown only now') }}</p>
            <div class="mt-2 rounded-lg border-2 border-dashed border-ink-3 bg-card p-4">
                <p class="text-[12px] uppercase tracking-wide text-ink-3">{{ __('Gede Maitree Club · member app') }}</p>
                <p class="mt-1 font-semibold">{{ $slip['name'] }} · <span class="num">{{ $family->family_no }}</span></p>
                <p class="mt-2 text-[14px]">{{ __('Open') }} <span class="font-semibold">{{ route('member.login') }}</span></p>
                <p class="text-[14px]">{{ __('Mobile number') }}: <span class="num font-semibold">{{ $slip['phone'] }}</span></p>
                <p class="text-[14px]">{{ __('Password') }}: <span class="num font-semibold text-[16px] tracking-wider" data-temp-password>{{ $slip['password'] }}</span></p>
            </div>
            <p class="mt-2 text-sm text-ink-2">{{ __('Tell it to them in person or print this page; ask them to change it after signing in.') }}</p>
            <button type="button" onclick="window.print()" class="mt-2 btn btn-line btn-sm" data-no-print><x-icon name="printer" />{{ __('Print') }}</button>
        </div>
    @endif

    <div class="mt-3 flex flex-wrap items-start justify-between gap-3">
        <div>
            <p class="text-sm font-semibold num text-sindoor">{{ $family->family_no }} · {{ $family->status->label() }}</p>
            <h1 class="font-display text-[2rem] leading-tight">{{ $family->tr('head_name') }}</h1>
            <p class="text-ink-2">
                @if ($family->phone)<a href="tel:+91{{ $family->phone }}" class="num hover:underline">{{ digits($family->phone) }}</a> · @endif
                {{ $family->address ?? __('No address') }}@if ($family->tr('area')) · {{ $family->tr('area') }}@endif
                @if ($family->joined_on) · {{ __('member since :year', ['year' => digits($family->joined_on->format('Y'))]) }}@endif
            </p>
        </div>
        <div class="flex flex-wrap gap-2" data-no-print>
            <a href="{{ route('admin.families.edit', $family) }}" class="btn btn-line"><x-icon name="pencil" />{{ __('Change details') }}</a>
            @can('fees.manage')
                <a href="{{ route('admin.dues.family', $family) }}" class="btn btn-line"><x-icon name="scroll-text" />{{ __('Dues') }}</a>
                <a href="{{ route('admin.collect', ['family' => $family->id]) }}" class="btn btn-primary"><x-icon name="hand-coins" />{{ __('Collect payment') }}</a>
            @endcan
        </div>
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-3 items-start" data-no-print>
        <div class="lg:col-span-2 space-y-4">
            <section class="paper-card p-5 sm:p-6" aria-labelledby="members-h">
                <h2 id="members-h" class="font-display text-xl">{{ __('Family members') }}</h2>
                <ul class="mt-3 divide-y divide-rule">
                    @foreach ($members as $member)
                        @php(['e' => $e, 'value' => $value] = $memberFields($member, 'member'.$member->id))
                        <li class="py-3">
                            <details @if ($e->any()) open @endif>
                                <summary class="cursor-pointer flex flex-wrap items-center gap-x-3 gap-y-1 list-none">
                                    <span class="font-semibold">{{ $member->tr('name') }}</span>
                                    @if ($member->is_head)<span class="chip bg-sindoor/10 text-sindoor-deep">{{ __('Head') }}</span>@endif
                                    <span class="text-[14px] text-ink-2">{{ $member->tr('relation') }}@if ($member->dob) · {{ __(':years years', ['years' => digits((int) $member->age())]) }}@endif @if ($member->blood_group) · {{ $member->blood_group }}@endif</span>
                                    <span class="ml-auto text-[13px] num text-ink-3">{{ $member->member_no }}</span>
                                </summary>
                                <form method="POST" action="{{ route('admin.families.members.update', [$family, $member]) }}" class="mt-3 grid sm:grid-cols-3 gap-3">
                                    @csrf @method('PUT')
                                    @include('admin.families.member-fields', ['id' => 'm'.$member->id, 'e' => $e, 'value' => $value, 'isHead' => $member->is_head])
                                    <div class="sm:col-span-3 flex flex-wrap gap-2">
                                        <button class="btn btn-primary btn-sm">{{ __('Save') }}</button>
                                    </div>
                                </form>
                                @unless ($member->is_head)
                                    <form method="POST" action="{{ route('admin.families.members.destroy', [$family, $member]) }}" class="mt-2">
                                        @csrf @method('DELETE')
                                        <button class="btn btn-ghost btn-sm text-sindoor-deep"><x-icon name="trash-2" />{{ __('Remove from the family') }}</button>
                                    </form>
                                @endunless
                            </details>
                        </li>
                    @endforeach
                </ul>

                @php(['e' => $e, 'value' => $value] = $memberFields(null, 'membernew'))
                <details class="mt-3 rounded-lg bg-paper-2 p-4" @if ($e->any()) open @endif>
                    <summary class="cursor-pointer font-semibold"><x-icon name="plus" class="w-4 h-4 inline" /> {{ __('Add a person') }}</summary>
                    <form method="POST" action="{{ route('admin.families.members.store', $family) }}" class="mt-3 grid sm:grid-cols-3 gap-3">
                        @csrf
                        @include('admin.families.member-fields', ['id' => 'mnew', 'e' => $e, 'value' => $value, 'isHead' => false])
                        <div class="sm:col-span-3"><button class="btn btn-primary btn-sm">{{ __('Add') }}</button></div>
                    </form>
                </details>
            </section>
        </div>

        <aside class="space-y-4">
            <section class="paper-card p-5">
                <h2 class="font-display text-xl">{{ __('Dues') }}</h2>
                @if ($due > 0)
                    <p class="mt-1 font-display text-[1.8rem] text-sindoor-deep num">{{ rupees($due) }}</p>
                    <p class="text-sm text-ink-2">{{ __(':count months due', ['count' => digits($dueMonths)]) }}</p>
                @else
                    <p class="mt-1 text-tulsi font-semibold">{{ __('Nothing due') }}</p>
                @endif
                @if ($lastPaid)<p class="mt-2 text-sm text-ink-2">{{ __('Last paid :date', ['date' => local_date($lastPaid->paid_at, 'j M Y')]) }} · <span class="num">{{ $lastPaid->receipt_no }}</span></p>@endif
            </section>

            <section class="paper-card p-5" aria-labelledby="accounts-h">
                <h2 id="accounts-h" class="font-display text-xl">{{ __('Sign-in accounts') }}</h2>
                <ul class="mt-2 space-y-3">
                    @forelse ($accounts as $account)
                        <li>
                            <p class="font-semibold">{{ $account->name }}</p>
                            <p class="text-sm text-ink-2 num">{{ $account->phone ? digits($account->phone) : '' }}@if (! str_ends_with($account->email, '.invalid')) · {{ $account->email }}@endif</p>
                            <p class="text-[13px] text-ink-3">{{ $account->last_login_at ? __('Last signed in :date', ['date' => local_date($account->last_login_at, 'j M Y')]) : __('Never signed in') }}</p>
                            @unless ($account->is_committee)
                                <details class="mt-1">
                                    <summary class="cursor-pointer text-sm font-semibold text-sindoor">{{ __('Forgot their password?') }}</summary>
                                    <form method="POST" action="{{ route('admin.families.accounts.reset', [$family, $account]) }}" class="mt-2">
                                        @csrf
                                        <p class="text-sm text-ink-2">{{ __('Makes a new temporary password and signs them out everywhere.') }}</p>
                                        <button class="mt-2 btn btn-line btn-sm">{{ __('Give a new password') }}</button>
                                    </form>
                                </details>
                            @endunless
                        </li>
                    @empty
                        <li class="text-ink-2 text-[15px]">{{ __('Nobody in this family can sign in to the member app yet.') }}</li>
                    @endforelse
                </ul>

                <details class="mt-4" @if ($errors->has('name') || $errors->has('phone')) open @endif>
                    <summary class="cursor-pointer font-semibold">{{ __('Make an account') }}</summary>
                    <form method="POST" action="{{ route('admin.families.accounts.store', $family) }}" class="mt-3 space-y-3">
                        @csrf
                        <x-field name="name" :label="__('Name')" :value="$accounts->isEmpty() ? $family->head_name : ''" required maxlength="120" />
                        <x-field name="phone" type="tel" :label="__('Mobile number')" :value="$accounts->isEmpty() ? $family->phone : ''" required inputmode="numeric" />
                        <x-field name="email" type="email" :label="__('Email (optional, for “Forgot password”)')" />
                        <button class="btn btn-primary btn-sm">{{ __('Make account') }}</button>
                    </form>
                </details>
            </section>
        </aside>
    </div>
</x-layouts.admin>
