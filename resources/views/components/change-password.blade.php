{{-- Change password (Auth\PasswordController). Errors come back in the "password" bag. --}}
@php($bag = $errors->getBag('password'))
<details {{ $attributes->merge(['class' => 'rounded-lg border border-rule bg-card p-4']) }} @if ($bag->any()) open @endif>
    <summary class="cursor-pointer font-semibold flex items-center gap-2"><x-icon name="lock" class="w-5 h-5" />{{ __('Change password') }}</summary>
    <form method="POST" action="{{ route('password.change') }}" class="mt-4 space-y-4 max-w-sm">
        @csrf @method('PUT')
        @foreach (['current_password' => __('Current password'), 'password' => __('New password (8 letters or more)'), 'password_confirmation' => __('New password again')] as $name => $label)
            <div>
                <label for="cp-{{ $name }}" class="label">{{ $label }}</label>
                <input id="cp-{{ $name }}" name="{{ $name }}" type="password" class="field" required autocomplete="{{ $name === 'current_password' ? 'current-password' : 'new-password' }}" @if ($bag->has($name)) aria-invalid="true" @endif>
                @if ($bag->has($name))<p class="field-error text-sindoor-deep"><x-icon name="circle-alert" />{{ $bag->first($name) }}</p>@endif
            </div>
        @endforeach
        <button class="btn btn-primary">{{ __('Change password') }}</button>
    </form>
</details>
