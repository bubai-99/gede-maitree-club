<x-layouts.admin :title="$poll->tr('question')">
    <a href="{{ route('admin.polls.index') }}" class="inline-flex items-center gap-1 h-9 text-sm font-semibold text-ink-2 hover:text-ink -ml-1"><x-icon name="arrow-left" class="w-4 h-4" />{{ __('AGM voting') }}</a>

    <div class="mt-2 flex flex-wrap items-start justify-between gap-3">
        <div class="max-w-2xl">
            <p class="text-sm font-semibold {{ $poll->isOpen() ? 'text-tulsi' : 'text-ink-3' }}">
                @if ($poll->isOpen())
                    {{ __('Voting open') }}@if ($poll->closes_at) · {{ __('closes :date', ['date' => local_date($poll->closes_at, 'j M Y, g:i a')]) }}@endif
                @elseif (! $poll->hasStarted())
                    {{ __('Opens :date', ['date' => local_date($poll->opens_at, 'j M Y, g:i a')]) }}
                @else
                    {{ __('Closed :date', ['date' => local_date($poll->endedAt(), 'j M Y, g:i a')]) }}
                @endif
            </p>
            <h1 class="font-display text-[2rem] leading-tight">{{ $poll->tr('question') }}</h1>
            @if ($poll->tr('details'))<p class="mt-2 text-ink-2 whitespace-pre-line">{{ $poll->tr('details') }}</p>@endif
        </div>
        @if ($poll->isOpen())
            <x-whatsapp-share :text="\App\Support\WhatsAppShare::poll($poll)" :label="__('Tell the WhatsApp group to vote')" />
        @elseif ($poll->hasEnded())
            <x-whatsapp-share :text="\App\Support\WhatsAppShare::poll($poll)" :label="__('Send the result to WhatsApp')" />
        @endif
        @can('polls.manage')
            <div class="flex gap-2">
                @if (! $poll->hasEnded())
                    <form method="POST" action="{{ route('admin.polls.close', $poll) }}">
                        @csrf
                        <button class="btn btn-line"><x-icon name="lock" />{{ __('Close voting now') }}</button>
                    </form>
                @endif
                @if ($turnout['voted'] === 0)
                    <form method="POST" action="{{ route('admin.polls.destroy', $poll) }}">
                        @csrf @method('DELETE')
                        <button class="btn btn-ghost text-sindoor-deep"><x-icon name="trash-2" />{{ __('Delete') }}</button>
                    </form>
                @endif
            </div>
        @endcan
    </div>

    <div class="mt-6 grid gap-4 lg:grid-cols-3 items-start">
        <section class="lg:col-span-2 paper-card p-5 sm:p-6" aria-labelledby="results-h">
            <h2 id="results-h" class="font-display text-xl">{{ $poll->hasEnded() ? __('Result') : __('Count so far') }}</h2>
            @unless ($poll->hasEnded())<p class="text-sm text-ink-3">{{ __('Members see the result only when voting closes.') }}</p>@endunless
            <ul class="mt-4 space-y-4">
                @foreach ($results as $row)
                    <li>
                        <div class="flex items-baseline justify-between gap-3">
                            <span class="font-semibold">{{ $row['label'] }}@if ($row['leading'] && $poll->hasEnded()) <span class="chip bg-tulsi-wash text-tulsi ml-1">{{ __('Most votes') }}</span>@endif</span>
                            <span class="num text-ink-2">{{ digits($row['votes']) }} · {{ digits($row['percent']) }}%</span>
                        </div>
                        <div class="mt-1.5 h-3 rounded-full bg-paper-2 overflow-hidden" role="img" aria-label="{{ digits($row['percent']) }}%">
                            <div class="h-full rounded-full {{ $row['leading'] ? 'bg-sindoor' : 'bg-ink-3' }}" style="width: {{ $row['percent'] }}%"></div>
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>

        <aside class="paper-card p-5 sm:p-6">
            <h2 class="font-display text-xl">{{ __('Turnout') }}</h2>
            <p class="mt-2 font-display text-[2.2rem] leading-none num">{{ digits($turnout['voted']) }} <span class="text-lg text-ink-3">/ {{ digits($turnout['eligible']) }}</span></p>
            <p class="text-sm text-ink-2 mt-1">{{ __(':percent% of active families have voted', ['percent' => digits($turnout['percent'])]) }}</p>
            <div class="mt-3 h-2 rounded-full bg-paper-2 overflow-hidden"><div class="h-full bg-tulsi" style="width: {{ min(100, $turnout['percent']) }}%"></div></div>
            <p class="mt-4 text-[13px] text-ink-3 flex gap-2"><x-icon name="lock" class="w-4 h-4 shrink-0" />{{ __('Secret ballot: which family chose what is never recorded.') }}</p>
        </aside>
    </div>
</x-layouts.admin>
