<x-layouts.member :title="$meeting->tr('title')">
    <a href="{{ route('member.meetings.index') }}" class="inline-flex items-center gap-1 h-9 text-sm font-semibold text-ink-2 hover:text-ink -ml-1"><x-icon name="arrow-left" class="w-4 h-4" />{{ __('Meetings & minutes') }}</a>

    <p class="mt-2 text-sm font-semibold text-sindoor">{{ $meeting->kind->label() }}</p>
    <h1 class="font-display text-[1.7rem] lg:text-[2.1rem] leading-tight">{{ $meeting->tr('title') }}</h1>
    <p class="mt-1 text-[15px] text-ink-2">{{ local_date($meeting->starts_at, 'l j F Y, g:i a') }}@if ($meeting->tr('place')) · {{ $meeting->tr('place') }}@endif</p>

    @if ($meeting->isCancelled())
        <div class="mt-5 rounded-lg border-2 border-sindoor/40 bg-sindoor/5 p-4">
            <p class="font-semibold">{{ __('This meeting is cancelled.') }}</p>
            <p class="text-ink-2">{{ $meeting->cancel_reason }}</p>
        </div>
    @endif

    @if ($meeting->minutesPublished())
        @if ($meeting->decisionList() !== [])
            <section class="mt-5 rounded-lg border-2 border-tulsi bg-tulsi-wash/40 p-5" aria-labelledby="decisions-h">
                <h2 id="decisions-h" class="font-display text-xl">{{ __('Decisions') }}</h2>
                <ol class="mt-2 list-decimal pl-5 space-y-1">
                    @foreach ($meeting->decisionList() as $decision)<li>{{ $decision }}</li>@endforeach
                </ol>
            </section>
        @endif
        @if (trim((string) $meeting->tr('minutes')) !== '')
            <section class="mt-5 rounded-lg border border-rule bg-card p-5" aria-labelledby="minutes-h">
                <h2 id="minutes-h" class="font-display text-xl">{{ __('Minutes') }}</h2>
                <div class="mt-3 news-prose">{{ \App\Support\RichText::render($meeting->tr('minutes')) }}</div>
                @if ($meeting->members_present !== null)
                    <p class="mt-4 text-sm text-ink-2">{{ __(':count members present.', ['count' => digits($meeting->members_present)]) }}</p>
                @endif
            </section>
        @endif
    @endif

    @if (trim((string) $meeting->tr('agenda')) !== '')
        <section class="mt-5 rounded-lg border border-rule bg-card p-5" aria-labelledby="agenda-h">
            <h2 id="agenda-h" class="font-display text-xl">{{ __('Agenda') }}</h2>
            <div class="mt-3 news-prose">{{ \App\Support\RichText::render($meeting->tr('agenda')) }}</div>
        </section>
    @endif

    @if ($polls->isNotEmpty())
        <section class="mt-5 rounded-lg border border-rule bg-card p-5">
            <h2 class="font-display text-xl">{{ __('Voting') }}</h2>
            <ul class="mt-2 divide-y divide-rule">
                @foreach ($polls as $poll)
                    <li><a href="{{ route('member.polls.show', $poll) }}" class="flex items-center gap-3 py-3 group"><x-icon name="vote" class="w-5 h-5 text-sindoor shrink-0" /><span class="flex-1 font-semibold group-hover:underline">{{ $poll->tr('question') }}</span><span class="text-[13px] text-ink-3">{{ $poll->isOpen() ? __('Voting open') : __('Closed') }}</span></a></li>
                @endforeach
            </ul>
        </section>
    @endif
</x-layouts.member>
