@props(['toast' => ''])
{{-- One-off messages after a form is sent (stored in the session as a translation key, with optional :placeholders). --}}
{{-- toast: classes for the toasts' place (a layout whose header is another height sets --toast-top) --}}
@php
    $replace = is_array(session('status_replace')) ? session('status_replace') : [];
@endphp
{{-- A toast under the header (top right on a computer, full width on a phone): a success hides itself after
     a few seconds (kept while the pointer is on it), an error stays until closed. Without scripts it simply shows. --}}
@if (session('status') || session('error'))
    <div class="toast-stack {{ $toast }}" data-no-print>
        @foreach (['status' => ['success', 'circle-check', 'status'], 'error' => ['error', 'circle-alert', 'alert']] as $key => [$kind, $icon, $role])
            @if (session($key))
                <div class="toast toast-{{ $kind }}" role="{{ $role }}" x-data="{ open: true, timer: 0, hide() { this.open = false }, wait() { @if ($kind === 'success') this.timer = setTimeout(() => this.hide(), 6000) @endif }, stay() { clearTimeout(this.timer) } }"
                     x-init="wait()" x-show="open" @mouseenter="stay()" @mouseleave="wait()" @focusin="stay()" @keydown.escape="hide()"
                     x-transition:enter="toast-enter" x-transition:enter-start="toast-from" x-transition:leave="toast-leave" x-transition:leave-end="toast-from">
                    <span class="toast-icon"><x-icon name="{{ $icon }}" class="w-[18px] h-[18px]" /></span>
                    <p class="toast-text">{{ __(session($key), $replace) }}</p>
                    <button type="button" class="toast-close" @click="hide()" aria-label="{{ __('Close') }}"><x-icon name="x" class="w-4 h-4" /></button>
                    @if ($kind === 'success')<span class="toast-timer" aria-hidden="true"></span>@endif
                </div>
            @endif
        @endforeach
    </div>
@endif
{{-- Form problems: one summary above the page, a link to each field (resources/js/forms.js marks the fields). --}}
@if ($errors->any())
    @php
        $problems = collect($errors->getMessages())->map(fn ($messages) => $messages[0]);
    @endphp
    <div {{ $attributes->merge(['class' => 'mx-auto max-w-[1160px] px-5 mt-4']) }} data-no-print>
        <div class="rounded-xl border border-sindoor/30 bg-sindoor-wash px-4 py-3.5 text-[15px] text-sindoor-deep" role="alert" tabindex="-1" data-error-summary>
            <p class="flex items-center gap-2.5 font-semibold"><x-icon name="circle-alert" class="w-5 h-5 shrink-0" />{{ trans_choice('Please check this and try again:|Please check these :count things and try again:', $problems->count(), ['count' => digits($problems->count())]) }}</p>
            <ul class="mt-2 ml-7 list-disc space-y-1">
                @foreach ($problems as $field => $message)
                    <li><a href="#" data-error-field="{{ $field }}" class="underline underline-offset-2 hover:no-underline">{{ $message }}</a></li>
                @endforeach
            </ul>
        </div>
    </div>
@endif
{{-- Laravel's own validation messages and field names (lang/*/validation.php), for resources/js/forms.js
     to check fields before a form is sent. The server still checks every form with the same rules. --}}
@php
    $rule = fn (string $key): string => (string) trans('validation.'.$key, ['attribute' => ':attribute']);
    $formMessages = [
        'required' => $rule('required'),
        'choose' => $rule('custom.kind.required'),
        'tick' => $rule('accepted'),
        'email' => $rule('email'),
        'url' => $rule('url'),
        'tooShort' => $rule('min.string'),
        'tooLong' => $rule('max.string'),
        'min' => $rule('min.numeric'),
        'max' => $rule('max.numeric'),
        'dateMin' => $rule('after_or_equal'),
        'dateMax' => $rule('before_or_equal'),
        'number' => $rule('numeric'),
        'whole' => $rule('integer'),
        'date' => $rule('date'),
        'format' => $rule('regex'),
        'file' => $rule('uploaded'),
        'thisField' => __('this field'),
        'attributes' => trans('validation.attributes'),
    ];
@endphp
<script type="application/json" id="form-messages">{!! json_encode($formMessages, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) !!}</script>
