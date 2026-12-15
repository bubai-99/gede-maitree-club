@php
    $editing = $meeting->exists;
    $title = $editing ? __('Change meeting') : __('Schedule a meeting');
@endphp
<x-layouts.admin :title="$title">
    <a href="{{ $editing ? route('admin.meetings.show', $meeting) : route('admin.meetings.index') }}" class="inline-flex items-center gap-1 h-9 text-sm font-semibold text-ink-2 hover:text-ink -ml-1"><x-icon name="arrow-left" class="w-4 h-4" />{{ __('Meetings & minutes') }}</a>
    <h1 class="mt-2 font-display text-[2rem] leading-tight">{{ $title }}</h1>

    <form method="POST" action="{{ $editing ? route('admin.meetings.update', $meeting) : route('admin.meetings.store') }}" class="mt-5 max-w-3xl paper-card p-5 sm:p-6 space-y-5"
        x-data="{ kind: @js(old('kind', $meeting->kind?->value ?? 'committee')) }">
        @csrf
        @if ($editing) @method('PUT') @endif

        <fieldset>
            <legend class="label">{{ __('Kind') }}</legend>
            <div class="grid grid-cols-2 gap-2 max-w-md">
                @foreach (\App\Enums\MeetingKind::cases() as $option)
                    <label class="cursor-pointer">
                        <input type="radio" name="kind" value="{{ $option->value }}" x-model="kind" class="peer sr-only">
                        <span class="flex items-center justify-center h-11 rounded-lg border border-rule bg-card font-semibold peer-checked:bg-ink peer-checked:text-paper peer-checked:border-ink peer-focus-visible:ring-2 peer-focus-visible:ring-sindoor">{{ $option->label() }}</span>
                    </label>
                @endforeach
            </div>
            <x-field-error name="kind" />
        </fieldset>

        <div class="grid sm:grid-cols-2 gap-4">
            <x-field name="title" :label="__('Title (English)')" :value="$meeting->title" required maxlength="150" placeholder="Committee meeting — Durga Puja budget" />
            <x-field name="title_bn" :label="__('Title (Bengali)')" :value="$meeting->title_bn" maxlength="150" />
        </div>
        <div class="grid sm:grid-cols-3 gap-4">
            <x-field name="starts_at" type="datetime-local" :label="__('Date and time')" :value="$meeting->starts_at?->format('Y-m-d\TH:i')" required />
            <x-field name="place" :label="__('Place (English)')" :value="$meeting->place" maxlength="150" placeholder="Club room" />
            <x-field name="place_bn" :label="__('Place (Bengali)')" :value="$meeting->place_bn" maxlength="150" />
        </div>
        <div class="grid sm:grid-cols-2 gap-4">
            <x-field name="agenda" :label="__('Agenda (English)')" :value="$meeting->agenda" textarea rows="7" maxlength="10000" :hint="__('One item per line, e.g. 1. Accounts for the year. **Bold** and lists work.')" />
            <x-field name="agenda_bn" :label="__('Agenda (Bengali)')" :value="$meeting->agenda_bn" textarea rows="7" maxlength="10000" />
        </div>

        <label class="flex items-start gap-3" x-show="kind === 'committee'">
            <input type="checkbox" name="open_to_members" value="1" class="mt-1 w-5 h-5 accent-[#2b2f36]" @checked(old('open_to_members', $meeting->open_to_members))>
            <span><span class="font-semibold">{{ __('Open to members') }}</span><span class="block text-sm text-ink-2">{{ __('Members see the agenda in their app, and the minutes once you publish them.') }}</span></span>
        </label>
        <p class="text-sm text-ink-2" x-show="kind === 'agm'" x-cloak>{{ __('The AGM is always open to members: they see the agenda now and the minutes once published.') }}</p>

        <button class="btn btn-primary">{{ $editing ? __('Save') : __('Schedule meeting') }}</button>
    </form>
</x-layouts.admin>
