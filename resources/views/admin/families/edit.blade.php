<x-layouts.admin :title="__('Change family details')">
    <a href="{{ route('admin.families.show', $family) }}" class="inline-flex items-center gap-1 h-9 text-sm font-semibold text-ink-2 hover:text-ink -ml-1"><x-icon name="arrow-left" class="w-4 h-4" />{{ $family->family_no }}</a>
    <h1 class="mt-2 font-display text-[2rem] leading-tight">{{ __('Change family details') }}</h1>

    <form method="POST" action="{{ route('admin.families.update', $family) }}" class="mt-5 max-w-3xl paper-card p-5 sm:p-6 space-y-5">
        @csrf @method('PUT')
        <div class="grid sm:grid-cols-2 gap-4">
            <x-field name="head_name" :label="__('Head of family (English)')" :value="$family->head_name" required maxlength="120" />
            <x-field name="head_name_bn" :label="__('Head of family (Bengali)')" :value="$family->head_name_bn" maxlength="120" />
            <x-field name="phone" type="tel" :label="__('Mobile number')" :value="$family->phone" inputmode="numeric" />
            <x-field name="joined_on" type="date" :label="__('Member since')" :value="$family->joined_on?->toDateString()" max="{{ now()->toDateString() }}" />
        </div>
        <div class="grid sm:grid-cols-[2fr_1fr] gap-4">
            <x-field name="address" :label="__('Address')" :value="$family->address" maxlength="255" />
            <div>
                <label for="f-area" class="label">{{ __('Lane') }}</label>
                <select id="f-area" name="area" class="field">
                    <option value="">—</option>
                    @foreach ($areas as $lane)<option value="{{ $lane['name'] }}" @selected(old('area', $family->area) === $lane['name'])>{{ $lane['name'] }}</option>@endforeach
                    @if ($family->area && ! collect($areas)->contains('name', $family->area))<option value="{{ $family->area }}" selected>{{ $family->area }}</option>@endif
                </select>
            </div>
        </div>

        <fieldset>
            <legend class="label">{{ __('Status') }}</legend>
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 max-w-xl">
                @foreach (\App\Enums\FamilyStatus::cases() as $option)
                    <label class="cursor-pointer">
                        <input type="radio" name="status" value="{{ $option->value }}" class="peer sr-only" @checked(old('status', $family->status->value) === $option->value)>
                        <span class="flex items-center justify-center h-11 rounded-lg border border-rule bg-card font-semibold text-sm peer-checked:bg-ink peer-checked:text-paper peer-checked:border-ink peer-focus-visible:ring-2 peer-focus-visible:ring-sindoor">{{ $option->label() }}</span>
                    </label>
                @endforeach
            </div>
            <p class="mt-2 text-sm text-ink-2">{{ __('Only active families get monthly dues and can vote. A family that leaves is marked Left; its receipts stay.') }}</p>
        </fieldset>

        <button class="btn btn-primary">{{ __('Save') }}</button>
    </form>
</x-layouts.admin>
