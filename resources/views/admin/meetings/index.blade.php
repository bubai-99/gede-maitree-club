@php
    $status = function (\App\Models\Meeting $m): array {
        if ($m->isCancelled()) return [__('Cancelled'), 'bg-paper-2 text-ink-3'];
        if ($m->isUpcoming()) return [__('Upcoming'), 'bg-marigold-wash text-turmeric'];
        if ($m->minutesPublished()) return [__('Minutes published'), 'bg-tulsi-wash text-tulsi'];
        if ($m->hasMinutes()) return [__('Minutes in draft'), 'bg-marigold-wash text-turmeric'];
        return [__('Minutes not written'), 'bg-sindoor/10 text-sindoor-deep'];
    };
@endphp
<x-layouts.admin :title="__('Meetings & minutes')">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="font-display text-[2rem] leading-tight">{{ __('Meetings & minutes') }}</h1>
            <p class="mt-1 text-ink-2">{{ __('Committee meetings and the AGM: agenda before, minutes and decisions after.') }}</p>
        </div>
        @can('meetings.manage')
            <a href="{{ route('admin.meetings.create') }}" class="btn btn-primary"><x-icon name="plus" />{{ __('Schedule a meeting') }}</a>
        @endcan
    </div>

    <h2 class="mt-6 font-display text-xl">{{ __('Coming up') }}</h2>
    <ul class="mt-3 rounded-xl border border-rule bg-card divide-y divide-rule">
        @forelse ($upcoming as $meeting)
            <li>
                <a href="{{ route('admin.meetings.show', $meeting) }}" class="flex items-center gap-4 px-4 py-3 hover:bg-paper-2">
                    <span class="w-14 text-center shrink-0">
                        <span class="block font-display text-2xl leading-none num">{{ local_date($meeting->starts_at, 'j') }}</span>
                        <span class="block text-[12px] uppercase text-ink-3">{{ local_date($meeting->starts_at, 'M') }}</span>
                    </span>
                    <span class="min-w-0 flex-1">
                        <span class="block font-semibold">{{ $meeting->tr('title') }}</span>
                        <span class="block text-[13px] text-ink-2">{{ $meeting->kind->label() }} · {{ local_date($meeting->starts_at, 'D, g:i a') }}@if ($meeting->tr('place')) · {{ $meeting->tr('place') }}@endif @if ($meeting->open_to_members) · {{ __('Open to members') }}@endif</span>
                    </span>
                    <x-icon name="chevron-right" class="w-4 h-4 text-ink-3" />
                </a>
            </li>
        @empty
            <li class="px-4 py-6 text-ink-2">{{ __('No meeting scheduled.') }}</li>
        @endforelse
    </ul>

    <h2 class="mt-8 font-display text-xl">{{ __('Held') }}</h2>
    <div class="mt-3 overflow-x-auto rounded-xl border border-rule bg-card">
        <table class="khata-table">
            <thead><tr><th scope="col">{{ __('Date') }}</th><th scope="col">{{ __('Meeting') }}</th><th scope="col">{{ __('Members see') }}</th><th scope="col">{{ __('Minutes') }}</th></tr></thead>
            <tbody>
                @forelse ($past as $meeting)
                    @php([$label, $class] = $status($meeting))
                    <tr>
                        <td class="num whitespace-nowrap">{{ local_date($meeting->starts_at, 'j M Y') }}</td>
                        <td><a href="{{ route('admin.meetings.show', $meeting) }}" class="font-semibold hover:text-sindoor">{{ $meeting->tr('title') }}</a><span class="block text-[13px] text-ink-3">{{ $meeting->kind->label() }}</span></td>
                        <td>{{ $meeting->open_to_members ? __('Yes') : __('No') }}</td>
                        <td><span class="chip {{ $class }}">{{ $label }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="text-ink-2">{{ __('Nothing here yet.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-6">{{ $past->links() }}</div>
</x-layouts.admin>
