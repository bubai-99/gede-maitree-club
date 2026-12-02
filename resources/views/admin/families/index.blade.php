@php
    $statusChip = fn (\App\Enums\FamilyStatus $s): string => match ($s) {
        \App\Enums\FamilyStatus::Active => 'bg-tulsi-wash text-tulsi',
        \App\Enums\FamilyStatus::Pending => 'bg-marigold-wash text-turmeric',
        default => 'bg-paper-2 text-ink-3',
    };
@endphp
<x-layouts.admin :title="__('Families')">
    {{-- Filters and pages swap in place (resources/js/instant.js) --}}
    <div id="admin-families" data-instant class="instant-region">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="font-display text-[2rem] leading-tight">{{ __('Families') }}</h1>
            <p class="mt-1 text-ink-2">{{ __(':active active · :lapsed lapsed · :left left', ['active' => digits($counts['active'] ?? 0), 'lapsed' => digits($counts['lapsed'] ?? 0), 'left' => digits($counts['left'] ?? 0)]) }}@if (($counts['pending'] ?? 0) > 0) · {{ __(':count waiting for approval', ['count' => digits($counts['pending'])]) }}@endif</p>
        </div>
        <div class="flex gap-2">
            @can('data.import')<a href="{{ route('admin.import.index') }}" class="btn btn-line"><x-icon name="upload" />{{ __('Import') }}</a>@endcan
            <a href="{{ route('admin.families.create') }}" class="btn btn-primary"><x-icon name="plus" />{{ __('Add a family') }}</a>
        </div>
    </div>

    <form method="GET" class="mt-5 flex flex-wrap items-end gap-3">
        <div class="flex-1 min-w-[220px] max-w-md">
            <label for="f-q" class="label">{{ __('Search') }}</label>
            <input id="f-q" name="q" value="{{ request('q') }}" class="field h-10" placeholder="{{ __('Family number, name or mobile') }}">
        </div>
        <div>
            <label for="f-status" class="label">{{ __('Status') }}</label>
            <select id="f-status" name="status" class="field h-10">
                <option value="">{{ __('All') }}</option>
                @foreach (\App\Enums\FamilyStatus::cases() as $option)
                    <option value="{{ $option->value }}" @selected(request('status') === $option->value)>{{ $option->label() }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="f-area" class="label">{{ __('Lane') }}</label>
            <select id="f-area" name="area" class="field h-10">
                <option value="">{{ __('All') }}</option>
                @foreach ($areas as $lane)
                    <option value="{{ $lane['name'] }}" @selected(request('area') === $lane['name'])>{{ app()->getLocale() === 'bn' && $lane['name_bn'] ? $lane['name_bn'] : $lane['name'] }}</option>
                @endforeach
            </select>
        </div>
        <button class="btn btn-line h-10">{{ __('Filter') }}</button>
    </form>

    <div class="mt-6 overflow-x-auto rounded-xl border border-rule bg-card">
        <table class="khata-table">
            <thead><tr><th scope="col">{{ __('Family') }}</th><th scope="col">{{ __('Head of family') }}</th><th scope="col">{{ __('Mobile') }}</th><th scope="col">{{ __('Lane') }}</th><th scope="col" class="text-right">{{ __('Members') }}</th><th scope="col" class="text-right">{{ __('Due') }}</th><th scope="col">{{ __('Status') }}</th></tr></thead>
            <tbody>
                @forelse ($families as $family)
                    <tr>
                        <td class="num whitespace-nowrap"><a href="{{ route('admin.families.show', $family) }}" class="font-semibold hover:text-sindoor">{{ $family->family_no }}</a></td>
                        <td>{{ $family->tr('head_name') }}@unless ($family->has_account)<span class="block text-[12.5px] text-ink-3">{{ __('No sign-in account') }}</span>@endunless</td>
                        <td class="num">{{ $family->phone ? digits($family->phone) : '—' }}</td>
                        <td>{{ $family->tr('area') ?? '—' }}</td>
                        <td class="num text-right">{{ digits($family->members_count) }}</td>
                        <td class="amt {{ (int) $family->due_total > 0 ? 'text-sindoor-deep' : 'text-ink-3' }}">{{ (int) $family->due_total > 0 ? rupees((int) $family->due_total) : '—' }}</td>
                        <td><span class="chip {{ $statusChip($family->status) }}">{{ $family->status->label() }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-ink-2">{{ __('No family matches.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-6">{{ $families->links() }}</div>
    </div>
</x-layouts.admin>
