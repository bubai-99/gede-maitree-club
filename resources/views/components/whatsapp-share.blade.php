{{-- "Send to the WhatsApp group": opens WhatsApp with $text written in (App\Support\WhatsAppShare). --}}
@props(['text', 'label' => null])
<a href="{{ \App\Support\WhatsAppShare::link($text) }}" target="_blank" rel="noopener" {{ $attributes->merge(['class' => 'btn btn-line']) }}
    title="{{ __('Opens WhatsApp with the message written in. Pick the club group and press send.') }}">
    <x-icon name="message-circle" /><span>{{ $label ?? __('Send to WhatsApp group') }}</span>
</a>
