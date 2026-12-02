{{-- Fields of one family member. $id: prefix for element ids; $e: its error bag; $value(field): current value. --}}
@foreach (['name' => [__('Name (English)'), 'text', true], 'name_bn' => [__('Name (Bengali)'), 'text', false], 'relation' => [__('Relation'), 'text', false], 'dob' => [__('Date of birth'), 'date', false], 'phone' => [__('Mobile number'), 'tel', false]] as $field => [$label, $type, $required])
    <div>
        <label for="{{ $id }}-{{ $field }}" class="label">{{ $label }}</label>
        <input id="{{ $id }}-{{ $field }}" name="{{ $field }}" type="{{ $type }}" value="{{ $value($field) }}" class="field h-10" @if ($required) required @endif
            @if ($type === 'date') max="{{ now()->subDay()->toDateString() }}" @endif @if ($e->has($field)) aria-invalid="true" @endif>
        @if ($e->has($field))<p class="field-error text-sindoor-deep"><x-icon name="circle-alert" />{{ $e->first($field) }}</p>@endif
    </div>
@endforeach
<div>
    <label for="{{ $id }}-blood" class="label">{{ __('Blood group') }}</label>
    <select id="{{ $id }}-blood" name="blood_group" class="field h-10">
        <option value="">—</option>
        @foreach (\App\Models\Member::BLOOD_GROUPS as $group)<option @selected($value('blood_group') === $group)>{{ $group }}</option>@endforeach
    </select>
</div>
@unless ($isHead)
    <label class="sm:col-span-3 flex items-center gap-2 text-[15px]">
        <input type="checkbox" name="is_head" value="1" class="w-5 h-5 accent-[#2b2f36]"> {{ __('Make this person the head of the family') }}
    </label>
@endunless
