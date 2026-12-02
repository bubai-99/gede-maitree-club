<x-layouts.member :title="$poll->tr('question')">
    <a href="{{ route('member.polls.index') }}" class="inline-flex items-center gap-1 h-9 text-sm font-semibold text-ink-2 hover:text-ink -ml-1"><x-icon name="arrow-left" class="w-4 h-4" />{{ __('Voting') }}</a>

    <p class="mt-2 text-sm font-semibold {{ $poll->isOpen() ? 'text-sindoor' : 'text-ink-3' }}">
        @if ($poll->isOpen())
            {{ __('Voting open') }}@if ($poll->closes_at) · {{ __('closes :date', ['date' => local_date($poll->closes_at, 'j M Y, g:i a')]) }}@endif
        @else
            {{ __('Closed :date', ['date' => local_date($poll->endedAt(), 'j M Y, g:i a')]) }}
        @endif
    </p>
    <h1 class="font-display text-[1.7rem] lg:text-[2.1rem] leading-tight">{{ $poll->tr('question') }}</h1>
    @if ($poll->tr('details'))<p class="mt-2 text-[15px] text-ink-2 whitespace-pre-line">{{ $poll->tr('details') }}</p>@endif

    @if ($results !== null)
        <section class="mt-5 rounded-lg border border-rule bg-card p-5" aria-labelledby="result-h">
            <h2 id="result-h" class="font-display text-xl">{{ __('Result') }}</h2>
            <ul class="mt-4 space-y-4">
                @foreach ($results as $row)
                    <li>
                        <div class="flex items-baseline justify-between gap-3">
                            <span class="font-semibold">{{ $row['label'] }}@if ($row['leading']) <span class="chip bg-tulsi-wash text-tulsi ml-1">{{ __('Most votes') }}</span>@endif</span>
                            <span class="num text-ink-2">{{ digits($row['votes']) }} · {{ digits($row['percent']) }}%</span>
                        </div>
                        <div class="mt-1.5 h-3 rounded-full bg-paper-2 overflow-hidden" role="img" aria-label="{{ digits($row['percent']) }}%">
                            <div class="h-full rounded-full {{ $row['leading'] ? 'bg-sindoor' : 'bg-ink-3' }}" style="width: {{ $row['percent'] }}%"></div>
                        </div>
                    </li>
                @endforeach
            </ul>
            <p class="mt-4 text-sm text-ink-2">{{ __(':voted of :eligible families voted.', ['voted' => digits($turnout['voted']), 'eligible' => digits($turnout['eligible'])]) }}</p>
        </section>
    @elseif ($hasVoted)
        <div class="mt-5 rounded-lg border-2 border-tulsi bg-tulsi-wash/50 p-5 flex gap-3">
            <x-icon name="circle-check" class="w-6 h-6 text-tulsi shrink-0" />
            <div>
                <p class="font-semibold">{{ __('Your family has voted') }}</p>
                <p class="text-[15px] text-ink-2 mt-0.5">{{ __('The result is shown here when voting closes.') }}</p>
            </div>
        </div>
    @else
        <form method="POST" action="{{ route('member.polls.vote', $poll) }}" class="mt-5 rounded-lg border border-rule bg-card p-5 space-y-3">
            @csrf
            <fieldset>
                <legend class="font-semibold">{{ __('Your family’s choice') }}</legend>
                <div class="mt-3 space-y-2">
                    @foreach ($poll->options as $option)
                        <label class="flex items-center gap-3 rounded-lg border border-rule px-4 min-h-12 cursor-pointer has-[:checked]:border-sindoor has-[:checked]:bg-sindoor/5">
                            <input type="radio" name="choice" value="{{ $option['key'] }}" class="w-5 h-5 accent-[#b3261e]" required>
                            <span class="font-semibold">{{ \App\Models\Poll::optionLabel($option) }}</span>
                        </label>
                    @endforeach
                </div>
                <x-field-error name="choice" />
            </fieldset>
            <p class="text-sm text-ink-2 flex gap-2"><x-icon name="lock" class="w-4 h-4 shrink-0 mt-0.5" />{{ __('One vote per family, and it cannot be changed. Your choice is secret.') }}</p>
            <button class="btn btn-primary w-full h-12 text-base">{{ __('Cast vote') }}</button>
        </form>
    @endif
</x-layouts.member>
