{{-- The logo is sent inside the email (not linked), so it shows even when the site cannot be reached from the
     reader's mail service. Mail clients do not draw SVG: the built-in mark has a PNG copy for this. --}}
@props(['url', 'mailerMessage' => null])
@php
    $logo = \App\Models\Setting::brand()['logo'];
    $logoPath = $logo ? \Illuminate\Support\Facades\Storage::disk('public')->path($logo) : public_path('images/logo-email.png');
@endphp
<tr>
<td class="header">
<a href="{{ $url }}">
@if ($mailerMessage && is_file($logoPath))
<img src="{{ $mailerMessage->embed($logoPath) }}" class="logo" width="44" height="44" alt="">
@endif
{!! $slot !!}
</a>
</td>
</tr>
