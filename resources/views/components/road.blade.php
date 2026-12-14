{{--
    Decoration: a delivery trip on a night highway. The truck loads at a depot, passes a checkpoint,
    unloads at a store, and starts over (resources/js/ui/road.js runs it). Drawn for a dark `bg-hero`
    panel. With reduced motion the truck just stands there.
--}}
@php
    // One stretch of skyline, 600 wide: [x, width, height]. Drawn twice, so the loop has no seam.
    $buildings = [
        [0, 34, 30], [40, 22, 52], [68, 46, 22], [126, 28, 44], [160, 18, 64], [184, 40, 34], [240, 52, 18],
        [300, 24, 48], [330, 36, 28], [380, 20, 70], [406, 44, 38], [466, 30, 24], [504, 26, 56], [538, 48, 30],
    ];
@endphp

<div {{ $attributes->class('road') }} aria-hidden="true" data-road>

    <svg class="road-city text-white/10" viewBox="0 0 1200 80" preserveAspectRatio="none" fill="currentColor">
        @foreach ([0, 600] as $offset)
            @foreach ($buildings as [$x, $width, $height])
                <rect x="{{ $x + $offset }}" y="{{ 80 - $height }}" width="{{ $width }}" height="{{ $height }}" rx="2" />
            @endforeach
        @endforeach
    </svg>

    {{-- The depot --}}
    <svg class="road-prop w-24" data-road-prop="load" viewBox="0 0 96 76" fill="none">
        <path d="M2 28 48 4l46 24v48H2z" class="fill-indigo-200" />
        <path d="M2 28 48 4l46 24" class="stroke-white" stroke-width="4" stroke-linejoin="round" />
        <rect x="24" y="38" width="48" height="38" rx="2" class="fill-indigo-950" />
        <path d="M24 46h48M24 54h48" class="stroke-indigo-700" stroke-width="2" />
        <rect x="30" y="62" width="13" height="13" rx="1.500" class="fill-amber-300" />
        <rect x="46" y="62" width="13" height="13" rx="1.500" class="fill-amber-400" />
    </svg>

    {{-- The store --}}
    <svg class="road-prop w-24" data-road-prop="unload" viewBox="0 0 96 76" fill="none">
        <rect x="6" y="20" width="84" height="56" rx="3" class="fill-white" />
        <rect x="14" y="4" width="68" height="14" rx="3" class="fill-amber-300" />
        <path d="M2 22h92v10a11.500 8 0 0 1-23 0 11.500 8 0 0 1-23 0 11.500 8 0 0 1-23 0 11.500 8 0 0 1-23 0z" class="fill-rose-400" />
        <rect x="16" y="48" width="26" height="28" rx="2" class="fill-indigo-950" />
        <rect x="52" y="48" width="28" height="17" rx="2" class="fill-sky-200" />
    </svg>

    {{-- The checkpoint: its arm lifts when the truck is cleared. --}}
    <svg class="road-prop w-20" data-road-prop="checkpoint" viewBox="0 0 80 76" fill="none">
        <rect x="52" y="26" width="26" height="50" rx="3" class="fill-white" />
        <rect x="57" y="33" width="16" height="13" rx="2" class="fill-indigo-950" />
        <path d="M49 26h32l-5-9H54z" class="fill-rose-400" />
        <g class="road-arm">
            <rect x="2" y="49" width="52" height="7" rx="3.500" class="fill-white" />
            <path d="M10 49h9v7h-9zM28 49h9v7h-9z" class="fill-rose-500" />
        </g>
        <rect x="48" y="48" width="9" height="28" rx="2" class="fill-gray-300" />
    </svg>

    <div class="road-truck" data-road-truck>
        <span class="road-wind"><i></i><i></i><i></i></span>
        <span class="road-beam"></span>

        <svg class="road-rig" viewBox="0 0 220 100" fill="none">
            {{-- Trailer --}}
            <rect x="4" y="8" width="134" height="64" rx="7" class="fill-white" />
            <path d="M4 48h134v10H4z" class="fill-indigo-400" />
            <path d="M4 61h134v4H4z" class="fill-indigo-200" />
            {{-- Cab --}}
            <path d="M144 26h35c5 0 9 2.500 12 7l15 24c2 3 3 6 3 9v12h-65z" class="fill-indigo-300" />
            <path d="M154 34h23c3 0 5 1 7 4l10 17h-40z" class="fill-indigo-950" />
            <rect x="203" y="63" width="7" height="8" rx="2" class="fill-amber-300" />
            {{-- Chassis --}}
            <rect x="4" y="72" width="205" height="7" rx="3" class="fill-gray-900" />

            @foreach ([32, 62, 177] as $x)
                <g class="road-wheel">
                    <circle cx="{{ $x }}" cy="81" r="14" class="fill-gray-900" />
                    <circle cx="{{ $x }}" cy="81" r="7" class="fill-gray-300" />
                    <path d="M{{ $x }} 74v14M{{ $x - 7 }} 81h14" class="stroke-gray-600" stroke-width="2" />
                </g>
            @endforeach
        </svg>
    </div>

    <span class="road-line"></span>
</div>
