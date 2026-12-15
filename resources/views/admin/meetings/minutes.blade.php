@php
    $present = collect(old('attendees', $meeting->attendees ?? []))->map(fn ($id) => (int) $id)->all();
@endphp
<x-layouts.admin :title="__('Minutes')">
    <a href="{{ route('admin.meetings.show', $meeting) }}" class="inline-flex items-center gap-1 h-9 text-sm font-semibold text-ink-2 hover:text-ink -ml-1"><x-icon name="arrow-left" class="w-4 h-4" />{{ $meeting->tr('title') }}</a>
    <h1 class="mt-2 font-display text-[2rem] leading-tight">{{ __('Minutes') }}</h1>
    <p class="mt-1 text-ink-2">{{ $meeting->kind->label() }} · {{ local_date($meeting->starts_at, 'l j F Y, g:i a') }}</p>

    <form method="POST" action="{{ route('admin.meetings.minutes.save', $meeting) }}" class="mt-5 max-w-4xl paper-card p-5 sm:p-6 space-y-6">
        @csrf @method('PUT')

        <fieldset>
            <legend class="label">{{ __('Committee members present') }}</legend>
            <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-2">
                @foreach ($committee as $person)
                    <label class="flex items-center gap-2 rounded-lg border border-rule px-3 min-h-11 cursor-pointer has-[:checked]:border-ink has-[:checked]:bg-paper-2">
                        <input type="checkbox" name="attendees[]" value="{{ $person->id }}" class="w-5 h-5 accent-[#2b2f36]" @checked(in_array($person->id, $present, true))>
                        <span>{{ $person->name }}</span>
                    </label>
                @endforeach
            </div>
            <x-field-error name="attendees" />
        </fieldset>

        <x-field name="members_present" type="number" min="0" step="1" inputmode="numeric" class="max-w-xs"
            :label="$meeting->kind === \App\Enums\MeetingKind::Agm ? __('Members present (head count)') : __('Other members present (optional)')"
            :value="$meeting->members_present" />

        <div class="grid lg:grid-cols-2 gap-4">
            <x-field name="minutes" :label="__('Minutes (English)')" :value="$meeting->minutes" textarea rows="14" maxlength="20000"
                :hint="__('What was discussed, item by item. **Bold**, lists and headings work.')" />
            <x-field name="minutes_bn" :label="__('Minutes (Bengali)')" :value="$meeting->minutes_bn" textarea rows="14" maxlength="20000" />
        </div>

        <div class="grid lg:grid-cols-2 gap-4">
            <x-field name="decisions" :label="__('Decisions (English), one per line')" :value="implode(PHP_EOL, $meeting->decisions ?? [])" textarea rows="6" maxlength="5000"
                :hint="__('e.g. Durga Puja budget passed at ₹3,20,000. Shown at the top of the minutes.')" />
            <x-field name="decisions_bn" :label="__('Decisions (Bengali), one per line')" :value="implode(PHP_EOL, $meeting->decisions_bn ?? [])" textarea rows="6" maxlength="5000" />
        </div>

        <div class="flex flex-wrap items-center gap-3">
            <button class="btn btn-primary">{{ __('Save minutes') }}</button>
            <p class="text-sm text-ink-2">{{ __('Saved minutes stay a draft until you publish them on the meeting page.') }}</p>
        </div>
    </form>
</x-layouts.admin>
