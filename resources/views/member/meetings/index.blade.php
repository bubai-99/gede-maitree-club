<x-layouts.member :title="__('Meetings & minutes')">
    <h1 class="font-display text-[1.7rem] lg:text-[2.3rem] leading-tight">{{ __('Meetings & minutes') }}</h1>
    <p class="text-[15px] text-ink-2 mt-1">{{ __('The AGM and meetings open to members: the agenda before, the minutes after.') }}</p>

    <h2 class="mt-6 font-display text-xl">{{ __('Coming up') }}</h2>
    <ul class="mt-3 rounded-lg border border-rule bg-card divide-y divide-rule">
        @forelse ($upcoming as $meeting)
            <li>
                <a href="{{ route('member.meetings.show', $meeting) }}" class="flex items-center gap-4 px-4 py-3.5 group">
                    <span class="w-12 text-center shrink-0">
                        <span class="block font-display text-2xl leading-none num">{{ local_date($meeting->starts_at, 'j') }}</span>
                        <span class="block text-[12px] uppercase text-ink-3">{{ local_date($meeting->starts_at, 'M') }}</span>
                    </span>
                    <span class="min-w-0 flex-1">
                        <span class="block text-[12.5px] font-semibold text-sindoor">{{ $meeting->kind->label() }}</span>
                        <span class="block font-semibold leading-snug group-hover:underline">{{ $meeting->tr('title') }}</span>
                        <span class="block text-[13px] text-ink-2">{{ local_date($meeting->starts_at, 'D, g:i a') }}@if ($meeting->tr('place')) · {{ $meeting->tr('place') }}@endif</span>
                    </span>
                    <x-icon name="chevron-right" class="w-4 h-4 text-ink-3 shrink-0" />
                </a>
            </li>
        @empty
            <li class="px-4 py-8 text-center text-ink-2">{{ __('No meeting scheduled.') }}</li>
        @endforelse
    </ul>

    <h2 class="mt-8 font-display text-xl">{{ __('Minutes') }}</h2>
    <ul class="mt-3 rounded-lg border border-rule bg-card divide-y divide-rule">
        @forelse ($past as $meeting)
            <li>
                <a href="{{ route('member.meetings.show', $meeting) }}" class="flex items-center gap-3 px-4 py-3.5 group">
                    <x-icon name="file-text" class="w-5 h-5 text-ink-3 shrink-0" />
                    <span class="min-w-0 flex-1">
                        <span class="block font-semibold leading-snug group-hover:underline">{{ $meeting->tr('title') }}</span>
                        <span class="block text-[13px] text-ink-3">{{ $meeting->kind->label() }} · {{ local_date($meeting->starts_at, 'j M Y') }}</span>
                    </span>
                    <x-icon name="chevron-right" class="w-4 h-4 text-ink-3 shrink-0" />
                </a>
            </li>
        @empty
            <li class="px-4 py-8 text-center text-ink-2">{{ __('No minutes published yet.') }}</li>
        @endforelse
    </ul>
</x-layouts.member>
