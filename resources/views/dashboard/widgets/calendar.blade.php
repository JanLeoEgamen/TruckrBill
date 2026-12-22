{{-- A month of deliveries. Press a day to see its trips. Data: App\Support\Dashboard\TripCalendar. --}}
@php
    $kinds = \App\Support\Dashboard\TripCalendar::KINDS;
    $dots = ['planned' => 'bg-blue-500', 'road' => 'bg-emerald-500', 'done' => 'bg-gray-400'];
    $arrow = 'inline-flex h-10 min-w-10 items-center justify-center rounded-lg border border-gray-200 px-3 text-sm font-medium text-gray-600 transition hover:bg-gray-100 focus:outline-none focus-visible:ring-4 focus-visible:ring-indigo-200 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-gray-700';
@endphp

{{-- The arrows are plain links (they work without a script); pages/dashboard-calendar.js turns them into a
     background request to `data-url` and swaps what is inside this box, so the page does not move. --}}
<div data-dash-calendar data-url="{{ route('dashboard.calendar') }}">
<h3 class="mb-3 text-sm font-semibold text-gray-600 dark:text-gray-300">{{ __('Delivery calendar') }}</h3>

<x-work.card class="!p-3">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-2">
            <a href="{{ route('dashboard', ['month' => $month->copy()->subMonth()->format('Y-m')]) }}" data-cal-nav="prev" class="{{ $arrow }}" aria-label="{{ __('Previous month') }}">‹</a>
            <a href="{{ route('dashboard') }}" data-cal-nav="today" class="{{ $arrow }}">{{ __('Today') }}</a>
            <a href="{{ route('dashboard', ['month' => $month->copy()->addMonth()->format('Y-m')]) }}" data-cal-nav="next" class="{{ $arrow }}" aria-label="{{ __('Next month') }}">›</a>
        </div>
        <p class="text-base font-semibold text-gray-900 dark:text-white">{{ $month->translatedFormat('F Y') }}</p>
        <ul class="flex flex-wrap gap-3 text-xs text-gray-500 dark:text-gray-400">
            @foreach ($kinds as $kind => $label)
                <li class="flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-full {{ $dots[$kind] }}" aria-hidden="true"></span>{{ __($label) }}</li>
            @endforeach
        </ul>
    </div>

    <div data-cal-grid class="mt-3 grid grid-cols-7 gap-px overflow-hidden rounded-xl border border-gray-200 bg-gray-200 transition-opacity duration-150 dark:border-gray-700 dark:bg-gray-700">
        @for ($i = 0; $i < 7; $i++)
            <div class="bg-gray-50 py-2 text-center text-[11px] font-semibold uppercase text-gray-500 dark:bg-gray-800 dark:text-gray-400">{{ $start->copy()->addDays($i)->translatedFormat('D') }}</div>
        @endfor

        @for ($day = $start->copy(); $day->lte($end); $day->addDay())
            @php
                $date = $day->toDateString();
                $counts = $days[$date] ?? [];
                $tag = $counts ? 'a' : 'div';
            @endphp
            <{{ $tag }}
                @if ($counts) href="{{ route('trips.index', ['from' => $date, 'to' => $date]) }}" aria-label="{{ trans_choice(':count trip on :date|:count trips on :date', array_sum($counts), ['date' => $day->format('M j')]) }}" @endif
                class="flex min-h-16 flex-col items-start gap-1 p-1.5 sm:min-h-20 {{ $day->month === $month->month ? 'bg-white text-gray-700 dark:bg-gray-800 dark:text-gray-200' : 'bg-gray-50 text-gray-400 dark:bg-gray-900' }} {{ $counts ? 'transition hover:bg-indigo-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-indigo-500 dark:hover:bg-gray-700' : '' }}">
                <span class="flex h-6 w-6 items-center justify-center rounded-full text-xs tabular-nums {{ $day->isToday() ? 'bg-hero font-bold text-white' : '' }}">{{ $day->day }}</span>
                @foreach ($kinds as $kind => $label)
                    @if (! empty($counts[$kind]))
                        <span class="flex items-center gap-1 text-xs font-semibold tabular-nums text-gray-700 dark:text-gray-200">
                            <span class="h-2 w-2 shrink-0 rounded-full {{ $dots[$kind] }}" aria-hidden="true"></span>{{ $counts[$kind] }}
                            <span class="hidden font-normal text-gray-500 2xl:inline dark:text-gray-400">{{ __($label) }}</span>
                        </span>
                    @endif
                @endforeach
            </{{ $tag }}>
        @endfor
    </div>
</x-work.card>
</div>

{{-- Only the full page starts the script (the background reply is just the box above). --}}
@once
    @push('scripts')
        <x-page-module name="dashboard-calendar" />
    @endpush
@endonce
