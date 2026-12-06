@php
    $markOnly = $markOnly ?? false;
    $svgClass = $svgClass ?? 'public-logo-mark';
    $drawable = $drawable ?? false;

    // pathLength="1" menormalkan panjang tiap goresan sehingga animasi stroke drawing
    // cukup memakai stroke-dasharray/dashoffset 1 tanpa menghitung panjang kurva.
    $strokeAttrs = $drawable ? ' class="public-brand-stroke" pathLength="1"' : '';
@endphp

<svg class="{{ $svgClass }}" viewBox="0 0 48 40" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
    <path d="M6.5 22.5L24 8.5L41.5 22.5" stroke="currentColor" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round"{!! $strokeAttrs !!}/>
    <path d="M36.2 18.2V10.8" stroke="currentColor" stroke-width="3.2" stroke-linecap="round"{!! $strokeAttrs !!}/>
    <path d="M18.2 35.5V25C18.2 21.7967 20.7967 19.2 24 19.2C27.2033 19.2 29.8 21.7967 29.8 25V35.5" stroke="currentColor" stroke-width="3.2" stroke-linecap="butt"{!! $strokeAttrs !!}/>
</svg>
@if (! $markOnly)
    <span class="public-logo-text">NESTORA</span>
@endif
