{{--
    The app's mark. The logo uploaded in System Configuration when there is one (a picture with
    softly rounded corners: a square box, centred and cropped to fill it, so a photo looks right),
    else the built-in logo, a truck with a leaf (public/images/logo.svg; a little brighter in dark
    mode, see app.css).

    `aspect-square` keeps it square where a caller sizes only the height (`h-8 w-auto` in the menu).
    For a rounder or squarer look change `rounded-lg` below (`rounded-md` ... `rounded-2xl`).
--}}
@php($logoUrl = \App\Models\Setting::appLogoUrl())
@if ($logoUrl)
    <img src="{{ $logoUrl }}" alt="" aria-hidden="true" decoding="async" {{ $attributes->class(['aspect-square rounded-lg object-cover']) }}>
@else
    <img src="{{ asset('images/logo.svg') }}" alt="" aria-hidden="true" decoding="async" {{ $attributes->class(['app-logo-default aspect-square object-contain']) }}>
@endif
