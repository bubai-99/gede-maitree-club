@php
    $members = old('members', $prefill['members'] ?: [['name' => '', 'relation' => '', 'dob' => '']]);
@endphp
<x-layouts.admin :title="__('Add a family')">
    <a href="{{ route('admin.families.index') }}" class="inline-flex items-center gap-1 h-9 text-sm font-semibold text-ink-2 hover:text-ink -ml-1"><x-icon name="arrow-left" class="w-4 h-4" />{{ __('Families') }}</a>
    <h1 class="mt-2 font-display text-[2rem] leading-tight">{{ __('Add a family') }}</h1>
    @if ($enquiry)
        <p class="mt-1 text-ink-2">{{ __('From the membership application of :name, :date. It is marked handled when you save.', ['name' => $enquiry->name, 'date' => local_date($enquiry->created_at, 'j M Y')]) }}</p>
    @endif

    <form method="POST" action="{{ route('admin.families.store') }}" class="mt-5 max-w-3xl paper-card p-5 sm:p-6 space-y-6" x-data="{ members: @js(array_values($members)) }">
        @csrf
        @if ($enquiry)<input type="hidden" name="enquiry_id" value="{{ $enquiry->id }}">@endif

        <div class="grid sm:grid-cols-3 gap-4">
            <x-field name="family_no" :label="__('Family number')" :value="$familyNo" required maxlength="20" :hint="__('The next free number; change it to match an old card.')" />
            <x-field name="joined_on" type="date" :label="__('Member since')" :value="now()->toDateString()" max="{{ now()->toDateString() }}" />
        </div>

        <fieldset class="space-y-4">
            <legend class="font-display text-xl">{{ __('Head of family') }}</legend>
            <div class="grid sm:grid-cols-2 gap-4">
                <x-field name="head_name" :label="__('Name (English)')" :value="$prefill['head_name']" required maxlength="120" />
                <x-field name="head_name_bn" :label="__('Name (Bengali)')" maxlength="120" />
                <x-field name="phone" type="tel" :label="__('Mobile number')" :value="$prefill['phone']" inputmode="numeric" placeholder="98300 12345" />
                <x-field name="email" type="email" :label="__('Email (optional)')" :value="$prefill['email']" />
                <x-field name="dob" type="date" :label="__('Date of birth')" :value="$prefill['dob']" max="{{ now()->subDay()->toDateString() }}" />
                <div>
                    <label for="f-blood_group" class="label">{{ __('Blood group') }}</label>
                    <select id="f-blood_group" name="blood_group" class="field">
                        <option value="">—</option>
                        @foreach (\App\Models\Member::BLOOD_GROUPS as $group)<option @selected(old('blood_group', $prefill['blood_group']) === $group)>{{ $group }}</option>@endforeach
                    </select>
                </div>
            </div>
            <div class="grid sm:grid-cols-[2fr_1fr] gap-4">
                <x-field name="address" :label="__('Address')" :value="$prefill['address']" maxlength="255" />
                <div>
                    <label for="f-area" class="label">{{ __('Lane') }}</label>
                    <select id="f-area" name="area" class="field">
                        <option value="">—</option>
                        @foreach ($areas as $lane)<option value="{{ $lane['name'] }}" @selected(old('area', $prefill['area']) === $lane['name'])>{{ $lane['name'] }}</option>@endforeach
                    </select>
                </div>
            </div>
        </fieldset>

        <fieldset>
            <legend class="font-display text-xl">{{ __('Others in the family') }}</legend>
            <div class="mt-3 space-y-2">
                <template x-for="(member, i) in members" :key="i">
                    <div class="grid grid-cols-[1fr_auto] sm:grid-cols-[2fr_1fr_1fr_auto] gap-2 items-center">
                        <input class="field" :name="`members[${i}][name]`" x-model="member.name" placeholder="{{ __('Name') }}" maxlength="120" :aria-label="`{{ __('Name') }} ${i + 1}`">
                        <input class="field hidden sm:block" :name="`members[${i}][relation]`" x-model="member.relation" placeholder="{{ __('Relation, e.g. Wife') }}" maxlength="50" aria-label="{{ __('Relation') }}">
                        <input class="field hidden sm:block" type="date" :name="`members[${i}][dob]`" x-model="member.dob" aria-label="{{ __('Date of birth') }}">
                        <button type="button" class="btn btn-ghost btn-sm" @click="members.splice(i, 1)" aria-label="{{ __('Remove') }}"><x-icon name="trash-2" class="w-4 h-4" /></button>
                    </div>
                </template>
            </div>
            <button type="button" class="mt-2 btn btn-line btn-sm" x-show="members.length < 12" @click="members.push({ name: '', relation: '', dob: '' })"><x-icon name="plus" class="w-4 h-4" />{{ __('Add a person') }}</button>
        </fieldset>

        <label class="flex items-start gap-3">
            <input type="checkbox" name="make_account" value="1" class="mt-1 w-5 h-5 accent-[#2b2f36]" @checked(old('make_account', true))>
            <span><span class="font-semibold">{{ __('Make a sign-in account for the head') }}</span>
            <span class="block text-sm text-ink-2">{{ __('Needs the mobile number. A temporary password is shown once on the next page, to print or tell them.') }}</span></span>
        </label>

        <button class="btn btn-primary"><x-icon name="check" />{{ __('Add family') }}</button>
    </form>
</x-layouts.admin>
