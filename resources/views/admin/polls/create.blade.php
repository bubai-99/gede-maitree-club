@php
    $options = old('options', [['label' => __('Yes'), 'label_bn' => 'হ্যাঁ'], ['label' => __('No'), 'label_bn' => 'না']]);
@endphp
<x-layouts.admin :title="__('New poll')">
    <a href="{{ route('admin.polls.index') }}" class="inline-flex items-center gap-1 h-9 text-sm font-semibold text-ink-2 hover:text-ink -ml-1"><x-icon name="arrow-left" class="w-4 h-4" />{{ __('AGM voting') }}</a>
    <h1 class="mt-2 font-display text-[2rem] leading-tight">{{ __('New poll') }}</h1>
    <p class="mt-1 text-ink-2 max-w-xl">{{ __('Once a family has voted, the question and choices cannot be changed. Check them before opening.') }}</p>

    <form method="POST" action="{{ route('admin.polls.store') }}" class="mt-5 max-w-2xl paper-card p-5 sm:p-6 space-y-5"
        x-data="{ options: @js(array_values($options)) }">
        @csrf
        <div class="grid sm:grid-cols-2 gap-4">
            <x-field name="question" :label="__('Question (English)')" required maxlength="200" />
            <x-field name="question_bn" :label="__('Question (Bengali)')" maxlength="200" />
        </div>
        <div class="grid sm:grid-cols-2 gap-4">
            <x-field name="details" :label="__('More about it (optional)')" textarea rows="3" maxlength="2000" />
            <x-field name="details_bn" :label="__('More about it, Bengali (optional)')" textarea rows="3" maxlength="2000" />
        </div>

        <fieldset>
            <legend class="label">{{ __('Choices') }}</legend>
            <div class="space-y-2">
                <template x-for="(option, i) in options" :key="i">
                    <div class="flex gap-2 items-center">
                        <span class="w-6 text-ink-3 num" x-text="i + 1"></span>
                        <input class="field" :name="`options[${i}][label]`" x-model="option.label" maxlength="80" :aria-label="`{{ __('Choice') }} ${i + 1}`" required>
                        <input class="field" :name="`options[${i}][label_bn]`" x-model="option.label_bn" maxlength="80" :aria-label="`{{ __('Choice in Bengali') }} ${i + 1}`" placeholder="{{ __('Bengali') }}">
                        <button type="button" class="btn btn-ghost btn-sm" x-show="options.length > 2" @click="options.splice(i, 1)" aria-label="{{ __('Remove choice') }}"><x-icon name="trash-2" class="w-4 h-4" /></button>
                    </div>
                </template>
            </div>
            <button type="button" class="mt-2 btn btn-line btn-sm" x-show="options.length < 8" @click="options.push({ label: '', label_bn: '' })"><x-icon name="plus" class="w-4 h-4" />{{ __('Add a choice') }}</button>
            <x-field-error name="options" />
        </fieldset>

        @if ($meetings->isNotEmpty())
            <div>
                <label for="f-meeting" class="label">{{ __('For meeting (optional)') }}</label>
                <select id="f-meeting" name="meeting_id" class="field max-w-md">
                    <option value="">{{ __('Not for a meeting') }}</option>
                    @foreach ($meetings as $option)
                        <option value="{{ $option->id }}" @selected((int) old('meeting_id', $meetingId) === $option->id)>{{ $option->kind->label() }} · {{ local_date($option->starts_at, 'j M Y') }} · {{ $option->tr('title') }}</option>
                    @endforeach
                </select>
                <x-field-error name="meeting_id" />
            </div>
        @endif

        <div class="grid sm:grid-cols-2 gap-4">
            <x-field name="opens_at" type="datetime-local" :label="__('Voting opens')" :hint="__('Leave empty to open now.')" />
            <x-field name="closes_at" type="datetime-local" :label="__('Voting closes')" :value="now()->addDays(7)->setTime(20, 0)->format('Y-m-d\TH:i')" required />
        </div>

        <div class="rounded-lg bg-paper-2 p-4 text-[15px] text-ink-2 flex gap-3">
            <x-icon name="lock" class="w-5 h-5 shrink-0 mt-0.5" />
            <p>{{ __('Secret ballot: the app records that a family voted, and adds one to the count of their choice. Nobody, not even the committee, can see who chose what. Members see the result when voting closes.') }}</p>
        </div>

        <button class="btn btn-primary">{{ __('Open voting') }}</button>
    </form>
</x-layouts.admin>
