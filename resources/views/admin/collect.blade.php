@php
    $initialMonths = (int) old('months', $payable->count() ?: 1);
    $initialMode = old('mode', 'cash');
@endphp
<x-layouts.admin :title="__('Collect payment')">
    {{-- Filters and choices swap in place (resources/js/instant.js) --}}
    <div id="admin-collect" data-instant class="instant-region">
    <h1 class="font-display text-[2rem] leading-tight">{{ __('Collect payment') }}</h1>
    <p class="mt-1 text-ink-2">{{ __('Cash in hand or UPI. The receipt goes to the member’s app at once.') }}</p>

    <div class="mt-6 grid lg:grid-cols-12 gap-6 items-start">
        <div class="lg:col-span-7 space-y-6">
            {{-- 1 · Family --}}
            <section class="paper-card p-5 sm:p-6" aria-labelledby="fam-h">
                <h2 id="fam-h" class="label">{{ digits(1) }} · {{ __('Family') }}</h2>
                @if (! $family)
                    {{-- Every family, narrowed as you type (name in English or Bengali, family no., phone, lane) or to
                         those with dues; Enter or ↓ picks from the list. Without scripts, Find searches on the server. --}}
                    <div x-data="{ q: @js($query), dues: false, count: {{ $matches->count() }},
                            norm(s) { return String(s).toLowerCase().replace(/[০-৯]/g, (d) => '০১২৩৪৫৬৭৮৯'.indexOf(d)).replace(/\s+/g, ' ').trim() },
                            filter() {
                                if (!this.list()) return;
                                const words = this.norm(this.q).split(' ').filter(Boolean);
                                let n = 0;
                                this.list().querySelectorAll('[data-find]').forEach((li) => {
                                    const on = (!this.dues || li.dataset.due === '1') && words.every((w) => li.dataset.find.includes(w) || (/^\d+$/.test(w) && li.dataset.phone.includes(w)));
                                    li.hidden = !on; if (on) n++;
                                });
                                this.count = n;
                            },
                            list() { return this.$root.querySelector('#fam-list') },
                            shown() { return [...(this.list()?.querySelectorAll('[data-find]:not([hidden]) a') ?? [])] },
                            first() { return this.shown()[0] },
                            move(from, step) { const all = this.shown(); const i = all.indexOf(from) + step; if (i < 0) document.getElementById('fam-q').focus(); else all[Math.min(i, all.length - 1)]?.focus() } }"
                         x-init="filter(); $nextTick(() => { if (list()) list().scrollTop = 0 })">
                        <form method="GET" action="{{ route('admin.collect') }}" role="search" class="flex gap-2" data-instant-skip
                              @submit="if (first()) { $event.preventDefault(); first().click() }">
                            <label for="fam-q" class="sr-only">{{ __('Type a name, family no. or phone') }}</label>
                            <div class="relative flex-1 min-w-0">
                                <x-icon name="search" class="w-[18px] h-[18px] absolute left-3 top-1/2 -translate-y-1/2 text-ink-3 pointer-events-none" />
                                <input id="fam-q" name="q" value="{{ $query }}" x-model="q" @input="filter()" @keydown.down.prevent="first()?.focus()"
                                       type="search" class="field !pl-10" placeholder="{{ __('Type a name, family no. or phone') }}" autocomplete="off" autofocus
                                       aria-controls="fam-list" />
                            </div>
                            <button class="btn btn-ink shrink-0"><x-icon name="search" /><span class="sr-only sm:not-sr-only">{{ __('Find') }}</span></button>
                        </form>
                        <div class="mt-3 flex items-center gap-2 text-sm">
                            <button type="button" class="chip-filter" :aria-pressed="(!dues).toString()" @click="dues = false; filter()" x-cloak>{{ __('All') }}</button>
                            <button type="button" class="chip-filter" :aria-pressed="dues.toString()" @click="dues = true; filter()" x-cloak>{{ __('With dues') }}</button>
                            <span class="ml-auto text-ink-3" aria-live="polite" x-text="(count === 1 ? @js(__(':count family')) : @js(__(':count families'))).replace(':count', count.toLocaleString(document.documentElement.lang === 'bn' ? 'bn-IN' : 'en-IN'))">{{ trans_choice(':count family|:count families', $matches->count(), ['count' => digits($matches->count())]) }}</span>
                        </div>
                        <ul id="fam-list" class="mt-3 max-h-[min(60vh,460px)] overflow-y-auto overscroll-contain rounded-lg border border-rule divide-y divide-rule bg-card"
                            @keydown.down.prevent="move($event.target, 1)" @keydown.up.prevent="move($event.target, -1)">
                            @foreach ($matches as $match)
                                @php
                                    $find = mb_strtolower(implode(' ', array_filter([$match->head_name, $match->head_name_bn, $match->family_no, str_replace('MC-', '', (string) $match->family_no), $match->area, $match->area_bn])));
                                @endphp
                                <li data-find="{{ $find }}" data-phone="{{ $match->phone }}" data-due="{{ $match->due_total ? 1 : 0 }}">
                                    <a href="{{ route('admin.collect', ['family' => $match->id]) }}" class="px-3 py-2.5 flex items-center gap-3 hover:bg-paper-2 focus-visible:bg-paper-2 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-sindoor">
                                        <span class="min-w-0">
                                            <span class="block font-semibold truncate">{{ $match->tr('head_name') }}</span>
                                            <span class="block text-sm text-ink-3 num truncate">{{ $match->family_no }}@if ($match->tr('area')) · {{ $match->tr('area') }}@endif @if ($match->status !== \App\Enums\FamilyStatus::Active) · {{ __(ucfirst($match->status->value)) }}@endif</span>
                                        </span>
                                        <span class="ml-auto shrink-0 text-sm {{ $match->due_total ? 'font-semibold text-sindoor' : 'text-ink-3' }}">{{ $match->due_total ? __(':amount due', ['amount' => rupees((int) $match->due_total)]) : __('paid up') }}</span>
                                    </a>
                                </li>
                            @endforeach
                            <li class="px-3 py-3 text-ink-3" @if ($matches->isNotEmpty()) style="display: none" @endif x-show="count === 0">{{ __('No family matches') }}</li>
                        </ul>
                    </div>
                @endif
                @if ($family)
                    <div class="mt-1 flex items-start gap-3">
                        <p class="font-semibold text-lg min-w-0">{{ $family->tr('head_name') }} <span class="num text-ink-3 font-normal">· {{ $family->family_no }} · {{ $family->tr('area') }}</span></p>
                        <a href="{{ route('admin.collect') }}" class="btn btn-line btn-sm ml-auto shrink-0"><x-icon name="pencil" /><span>{{ __('Change family') }}</span></a>
                    </div>
                    <p class="text-sm mt-1 {{ $payable->isNotEmpty() ? 'text-sindoor' : 'text-tulsi' }}">
                        @if ($payable->isNotEmpty())
                            {{ trans_choice(':count month due (:months)|:count months due (:months)', $payable->count(), ['count' => digits($payable->count()), 'months' => $payable->map(fn ($due) => local_date($due->period, 'M y'))->implode(', ')]) }}
                        @else
                            {{ __('Paid up. Anything now is advance.') }}
                        @endif
                    </p>
                @endif
            </section>

            @if ($family && ! $done)
                <form method="POST" action="{{ route('admin.collect.store') }}" class="paper-card p-5 sm:p-6 space-y-6"
                    x-data="{ months: {{ $initialMonths }}, mode: @js($initialMode), dues: @js($dueAmounts), fee: {{ $fee }},
                        get amount() { let total = 0; for (let i = 0; i < this.months; i++) { total += i < this.dues.length ? this.dues[i] : this.fee; } return total; } }">
                    @csrf
                    <input type="hidden" name="family_id" value="{{ $family->id }}">
                    <fieldset>
                        <legend class="label">{{ digits(2) }} · {{ __('How many months?') }}</legend>
                        <div class="flex flex-wrap gap-2">
                            @foreach ($options as $m)
                                <label class="cursor-pointer">
                                    <input type="radio" name="months" value="{{ $m }}" x-model.number="months" class="peer sr-only" @checked($initialMonths === $m)>
                                    <span class="h-12 min-w-16 px-4 rounded-lg border border-rule bg-card font-semibold inline-flex flex-col items-center justify-center peer-checked:bg-ink peer-checked:text-paper peer-checked:border-ink peer-focus-visible:ring-2 peer-focus-visible:ring-sindoor">
                                        <span>{{ digits($m) }} <span class="font-normal text-sm opacity-75">{{ $m === 1 ? __('month') : __('months') }}</span></span>
                                        @if ($m === $payable->count())<span class="block text-[11px] font-semibold opacity-80 -mt-0.5">{{ __('clears dues') }}</span>@endif
                                    </span>
                                </label>
                            @endforeach
                        </div>
                        <x-field-error name="months" />
                    </fieldset>
                    <fieldset>
                        <legend class="label">{{ digits(3) }} · {{ __('Paid by') }}</legend>
                        <div class="grid grid-cols-2 gap-2 max-w-sm">
                            @foreach (['cash' => ['banknote', __('Cash')], 'upi' => ['smartphone', __('UPI')]] as $value => [$icon, $label])
                                <label class="cursor-pointer">
                                    <input type="radio" name="mode" value="{{ $value }}" x-model="mode" class="peer sr-only" @checked($initialMode === $value)>
                                    <span class="h-12 rounded-lg border border-rule bg-card font-semibold flex items-center justify-center gap-2 peer-checked:bg-ink peer-checked:text-paper peer-checked:border-ink peer-focus-visible:ring-2 peer-focus-visible:ring-sindoor"><x-icon :name="$icon" class="w-5 h-5" />{{ $label }}</span>
                                </label>
                            @endforeach
                        </div>
                        <div class="mt-3 max-w-sm" x-show="mode === 'upi'" x-cloak>
                            <label for="c-utr" class="label">{{ __('UTR (12 digits)') }}</label>
                            <input id="c-utr" name="utr" value="{{ old('utr') }}" class="field num" inputmode="numeric" maxlength="14" placeholder="412356789012" autocomplete="off" @error('utr') aria-invalid="true" aria-describedby="utr-error" @enderror />
                            <x-field-error name="utr" />
                        </div>
                    </fieldset>
                    <button class="btn btn-primary h-14 w-full text-[17px]">{{ __('Record') }} <span class="num" x-text="'₹' + amount.toLocaleString('{{ app()->getLocale() === 'bn' ? 'bn-IN' : 'en-IN' }}')"></span> {{ __('and issue receipt') }}</button>
                </form>
            @endif
        </div>

        <div class="lg:col-span-5">
            @if ($done)
                <p class="text-sm font-semibold text-ink-3 mb-2">{{ __('Receipt issued') }}</p>
                @include('partials.receipt', ['payment' => $done])
                @php($whatsapp = \App\Support\DueReminder::link($done->family, \App\Support\DueReminder::receiptMessage((string) $done->receipt_no, $done->amount)))
                <div class="mt-3 grid grid-cols-2 gap-2">
                    @if ($whatsapp)
                        <a target="_blank" rel="noopener" href="{{ $whatsapp }}" class="btn btn-line btn-sm"><x-icon name="message-circle" /><span>{{ __('Also send on WhatsApp') }}</span></a>
                    @endif
                    <a href="{{ route('admin.receipts.show', $done) }}" class="btn btn-line btn-sm"><x-icon name="printer" /><span>{{ __('Print') }}</span></a>
                </div>
                <a href="{{ route('admin.collect') }}" class="btn btn-ink w-full h-12 mt-3">{{ __('Collect from another family') }}</a>
                <details class="mt-4">
                    <summary class="cursor-pointer text-sm font-semibold text-sindoor">{{ __('Undo: cancel this receipt…') }}</summary>
                    <form method="POST" action="{{ route('admin.payments.cancel', $done) }}" class="mt-2 space-y-2">
                        @csrf
                        <label for="undo-reason" class="label">{{ __('Reason') }}</label>
                        <input id="undo-reason" name="reason" class="field" value="{{ __('Entered by mistake') }}" required maxlength="200">
                        <button class="btn btn-line btn-sm">{{ __('Cancel receipt') }}</button>
                        <p class="text-[13px] text-ink-3">{{ __('The number stays in the register marked cancelled, and a reversing entry goes into the khata.') }}</p>
                    </form>
                </details>
            @elseif ($family)
                <p class="text-sm font-semibold text-ink-3 mb-2">{{ __('Receipt preview') }}</p>
                <div class="receipt-paper relative bg-card border border-rule rounded-lg p-6">
                    <div class="flex items-center gap-3 border-b border-ink/20 pb-3">
                        <x-seal :size="48" :rotate="-4" />
                        <div class="leading-tight"><p class="font-display text-xl text-sindoor">{{ __('Gede Maitree Club') }}</p><p class="text-[11px] tracking-[0.14em] font-semibold text-ink-3">{{ __('MONEY RECEIPT') }}</p></div>
                        <p class="ml-auto text-right text-sm"><span class="block text-ink-3">{{ __('Receipt') }}</span><span class="font-semibold">{{ __('next no.') }}</span></p>
                    </div>
                    <p class="mt-4 text-[15px] leading-relaxed">{{ __('Received with thanks from') }} <strong>{{ $family->tr('head_name') }}</strong> (<span class="num">{{ $family->family_no }}</span>), {{ __('towards subscription.') }}</p>
                    <p class="mt-4 text-sm text-ink-3">{{ auth()->user()?->name }} · {{ local_date(now()) }}</p>
                </div>
            @else
                <div class="paper-card p-6 text-ink-2">
                    <x-icon name="hand-coins" class="w-8 h-8 text-sindoor" />
                    <p class="mt-2">{{ __('Find the family by name, family number or phone, pick the months and record. The receipt number comes from the Club book series and cannot be reused.') }}</p>
                </div>
            @endif
        </div>
    </div>
    </div>
</x-layouts.admin>
