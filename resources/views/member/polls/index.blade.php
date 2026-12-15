<x-layouts.member :title="__('Voting')">
    <h1 class="font-display text-[1.7rem] lg:text-[2.3rem] leading-tight">{{ __('Voting') }}</h1>
    <p class="text-[15px] text-ink-2 mt-1">{{ __('One vote per family. Your vote is secret: nobody can see what you chose.') }}</p>

    <h2 class="mt-6 font-display text-xl">{{ __('Open now') }}</h2>
    <ul class="mt-3 rounded-lg border border-rule bg-card divide-y divide-rule">
        @forelse ($open as $poll)
            <li>
                <a href="{{ route('member.polls.show', $poll) }}" class="flex gap-3 px-4 py-3.5 group items-center">
                    <x-icon name="vote" class="w-5 h-5 text-sindoor shrink-0" />
                    <span class="min-w-0 flex-1">
                        <span class="block font-semibold leading-snug group-hover:underline">{{ $poll->tr('question') }}</span>
                        <span class="block text-[13px] text-ink-3 mt-0.5">
                            @if ($voted->has($poll->id))
                                <span class="font-semibold text-tulsi">{{ __('Your family has voted') }}</span>
                            @else
                                <span class="font-semibold text-sindoor">{{ __('Not voted yet') }}</span>
                            @endif
                            @if ($poll->closes_at) · {{ __('closes :date', ['date' => local_date($poll->closes_at, 'j M, g:i a')]) }}@endif
                        </span>
                    </span>
                    <x-icon name="chevron-right" class="w-4 h-4 text-ink-3 shrink-0" />
                </a>
            </li>
        @empty
            <li class="px-4 py-8 text-center text-ink-2">{{ __('Nothing to vote on right now.') }}</li>
        @endforelse
    </ul>

    @if ($closed->isNotEmpty())
        <h2 class="mt-8 font-display text-xl">{{ __('Results') }}</h2>
        <ul class="mt-3 rounded-lg border border-rule bg-card divide-y divide-rule">
            @foreach ($closed as $poll)
                <li>
                    <a href="{{ route('member.polls.show', $poll) }}" class="flex gap-3 px-4 py-3.5 group items-center">
                        <x-icon name="chart-column" class="w-5 h-5 text-ink-3 shrink-0" />
                        <span class="min-w-0 flex-1">
                            <span class="block font-semibold leading-snug group-hover:underline">{{ $poll->tr('question') }}</span>
                            <span class="block text-[13px] text-ink-3 mt-0.5">{{ __('Closed :date', ['date' => local_date($poll->endedAt(), 'j M Y')]) }}</span>
                        </span>
                        <x-icon name="chevron-right" class="w-4 h-4 text-ink-3 shrink-0" />
                    </a>
                </li>
            @endforeach
        </ul>
    @endif
</x-layouts.member>
