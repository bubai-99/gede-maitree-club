<x-layouts.admin :title="$meeting->tr('title')">
    <a href="{{ route('admin.meetings.index') }}" class="inline-flex items-center gap-1 h-9 text-sm font-semibold text-ink-2 hover:text-ink -ml-1"><x-icon name="arrow-left" class="w-4 h-4" />{{ __('Meetings & minutes') }}</a>

    <div class="mt-2 flex flex-wrap items-start justify-between gap-3">
        <div class="max-w-2xl">
            <p class="text-sm font-semibold text-sindoor">{{ $meeting->kind->label() }}@if ($meeting->open_to_members) · {{ __('Open to members') }}@endif</p>
            <h1 class="font-display text-[2rem] leading-tight">{{ $meeting->tr('title') }}</h1>
            <p class="mt-1 text-ink-2">{{ local_date($meeting->starts_at, 'l j F Y, g:i a') }}@if ($meeting->tr('place')) · {{ $meeting->tr('place') }}@endif</p>
        </div>
        @can('meetings.manage')
            <div class="flex flex-wrap gap-2">
                @if (! $meeting->isCancelled() && ! $meeting->minutesPublished())
                    <a href="{{ route('admin.meetings.edit', $meeting) }}" class="btn btn-line"><x-icon name="pencil" />{{ __('Change') }}</a>
                    @unless ($meeting->isUpcoming())
                        <a href="{{ route('admin.meetings.minutes', $meeting) }}" class="btn btn-primary"><x-icon name="file-text" />{{ $meeting->hasMinutes() ? __('Edit minutes') : __('Write minutes') }}</a>
                    @endunless
                @endif
                @if ($meeting->isUpcoming())
                    <a href="{{ route('admin.polls.create', ['meeting' => $meeting->id]) }}" class="btn btn-line"><x-icon name="vote" />{{ __('Add a poll') }}</a>
                @endif
            </div>
        @endcan
        {{-- Members can open the link only for meetings open to them. --}}
        @if ($meeting->open_to_members && $meeting->isUpcoming())
            <x-whatsapp-share :text="\App\Support\WhatsAppShare::meeting($meeting)" :label="__('Send the meeting notice to WhatsApp')" />
        @elseif ($meeting->open_to_members && $meeting->minutesPublished())
            <x-whatsapp-share :text="\App\Support\WhatsAppShare::minutes($meeting)" :label="__('Send the decisions to WhatsApp')" />
        @endif
    </div>

    @if ($meeting->isCancelled())
        <div class="mt-5 rounded-lg border-2 border-sindoor/40 bg-sindoor/5 p-4">
            <p class="font-semibold">{{ __('Cancelled') }} · {{ local_date($meeting->cancelled_at, 'j M Y') }}</p>
            <p class="text-ink-2">{{ $meeting->cancel_reason }}</p>
        </div>
    @endif

    <div class="mt-6 grid gap-4 lg:grid-cols-3 items-start">
        <div class="lg:col-span-2 space-y-4">
            @if ($meeting->hasMinutes())
                <section class="paper-card p-5 sm:p-6" aria-labelledby="minutes-h">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h2 id="minutes-h" class="font-display text-xl">{{ __('Minutes') }}</h2>
                        @if ($meeting->minutesPublished())
                            <span class="chip bg-tulsi-wash text-tulsi">{{ __('Published :date', ['date' => local_date($meeting->minutes_published_at, 'j M Y')]) }}</span>
                        @else
                            <span class="chip bg-marigold-wash text-turmeric">{{ __('Draft: only the committee sees it') }}</span>
                        @endif
                    </div>
                    @if ($meeting->decisionList() !== [])
                        <div class="mt-4 rounded-lg bg-tulsi-wash/50 p-4">
                            <h3 class="font-semibold">{{ __('Decisions') }}</h3>
                            <ol class="mt-2 list-decimal pl-5 space-y-1">
                                @foreach ($meeting->decisionList() as $decision)<li>{{ $decision }}</li>@endforeach
                            </ol>
                        </div>
                    @endif
                    <div class="mt-4 news-prose">{{ \App\Support\RichText::render($meeting->tr('minutes')) }}</div>
                </section>
            @endif

            <section class="paper-card p-5 sm:p-6" aria-labelledby="agenda-h">
                <h2 id="agenda-h" class="font-display text-xl">{{ __('Agenda') }}</h2>
                @if (trim((string) $meeting->tr('agenda')) !== '')
                    <div class="mt-3 news-prose">{{ \App\Support\RichText::render($meeting->tr('agenda')) }}</div>
                @else
                    <p class="mt-2 text-ink-2">{{ __('No agenda written.') }}</p>
                @endif
            </section>
        </div>

        <aside class="space-y-4">
            <section class="paper-card p-5">
                <h2 class="font-display text-xl">{{ __('Attendance') }}</h2>
                @if ($present->isEmpty() && $meeting->members_present === null)
                    <p class="mt-2 text-ink-2">{{ __('Recorded with the minutes.') }}</p>
                @else
                    <p class="mt-2 text-sm text-ink-2">{{ __(':count committee members', ['count' => digits($present->count())]) }}@if ($meeting->members_present !== null) · {{ __(':count members', ['count' => digits($meeting->members_present)]) }}@endif</p>
                    <ul class="mt-2 text-[15px] space-y-0.5">@foreach ($present as $person)<li>{{ $person->name }}</li>@endforeach</ul>
                @endif
            </section>

            @if ($polls->isNotEmpty())
                <section class="paper-card p-5">
                    <h2 class="font-display text-xl">{{ __('Polls') }}</h2>
                    <ul class="mt-2 space-y-2">
                        @foreach ($polls as $poll)
                            <li><a href="{{ route('admin.polls.show', $poll) }}" class="font-semibold hover:text-sindoor">{{ $poll->tr('question') }}</a><span class="block text-[13px] text-ink-3">{{ $poll->isOpen() ? __('Voting open') : ($poll->hasEnded() ? __('Closed') : __('Not started')) }} · {{ __(':count voted', ['count' => digits($poll->ballots_count)]) }}</span></li>
                        @endforeach
                    </ul>
                </section>
            @endif

            @can('meetings.manage')
                @if ($meeting->hasMinutes() && ! $meeting->minutesPublished())
                    <form method="POST" action="{{ route('admin.meetings.publish', $meeting) }}" class="paper-card p-5 space-y-2">
                        @csrf
                        <p class="text-sm text-ink-2">{{ $meeting->open_to_members ? __('Members will read these minutes in their app. Once published they are locked.') : __('The minutes become the committee record. Once published they are locked.') }}</p>
                        <button class="btn btn-primary w-full"><x-icon name="badge-check" />{{ __('Publish minutes') }}</button>
                    </form>
                @elseif ($meeting->minutesPublished())
                    <details class="paper-card p-5">
                        <summary class="cursor-pointer font-semibold">{{ __('Reopen the minutes') }}</summary>
                        <form method="POST" action="{{ route('admin.meetings.reopen', $meeting) }}" class="mt-3 space-y-2">
                            @csrf
                            <x-field name="reason" :label="__('Why? (kept in the audit log)')" required minlength="3" maxlength="200" />
                            <button class="btn btn-line w-full">{{ __('Reopen for changes') }}</button>
                        </form>
                    </details>
                @endif

                @if ($meeting->isUpcoming())
                    <details class="paper-card p-5">
                        <summary class="cursor-pointer font-semibold text-sindoor-deep">{{ __('Cancel this meeting') }}</summary>
                        <form method="POST" action="{{ route('admin.meetings.cancel', $meeting) }}" class="mt-3 space-y-2">
                            @csrf
                            <x-field name="reason" :label="__('Reason (members see it)')" required minlength="3" maxlength="200" />
                            <button class="btn btn-line w-full">{{ __('Cancel meeting') }}</button>
                        </form>
                    </details>
                @endif
            @endcan
        </aside>
    </div>
</x-layouts.admin>
