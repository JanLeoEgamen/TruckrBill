{{--
    The app's mark. The logo uploaded in System Configuration when there is one (a picture with
    softly rounded corners: a square box, centred and cropped to fill it, so a photo looks right),
    else the built-in mark (a plain truck, a placeholder until a logo is uploaded), filled with the
    current text colour.

    `aspect-square` keeps it square where a caller sizes only the height (`h-8 w-auto` in the menu).
    For a rounder or squarer look change `rounded-lg` below (`rounded-md` ... `rounded-2xl`).

    `:custom="false"` keeps the built-in mark: for a faint watermark, where a coloured picture would
    not fit.
--}}
@props(['custom' => true])
@php($logoUrl = $custom ? \App\Models\Setting::appLogoUrl() : null)
@if ($logoUrl)
    <img src="{{ $logoUrl }}" alt="" aria-hidden="true" decoding="async" {{ $attributes->class(['aspect-square rounded-lg object-cover']) }}>
@else
    <svg viewBox="0 0 48 48" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" {{ $attributes }}>
        <rect x="3" y="11" width="25" height="21" rx="3"/>
        <path d="M31 17h7.5a3 3 0 0 1 2.3 1.1L45 23.5V32H31V17Z"/>
        <circle cx="13" cy="35.5" r="4.5"/>
        <circle cx="37" cy="35.5" r="4.5"/>
    </svg>
@endif
