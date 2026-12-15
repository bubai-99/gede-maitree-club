{{-- The club logo (resources/brand/logo-source.png, sized into public/images/logo). The old drawn seal's options
     (rotate, estd, color) are still accepted so every page keeps working; the logo is always shown upright and in
     its own colours. size: the width it shows at, in CSS pixels. --}}
@props(['size' => 96, 'rotate' => 0, 'estd' => true, 'color' => null])
@php
    $file = fn (int $w): string => asset('images/logo/logo-'.$w.'.webp');
    $pick = collect([64, 128, 256, 512])->first(fn (int $w): bool => $w >= $size * 2) ?? 512;
@endphp
<img src="{{ $file($pick) }}" srcset="{{ $file(64) }} 64w, {{ $file(128) }} 128w, {{ $file(256) }} 256w, {{ $file(512) }} 512w"
     sizes="{{ (int) $size }}px" width="{{ (int) $size }}" height="{{ (int) $size }}" alt="{{ __('Gede Maitree Club logo') }}"
     decoding="async" draggable="false" {{ $attributes->merge(['class' => 'club-logo']) }}>
