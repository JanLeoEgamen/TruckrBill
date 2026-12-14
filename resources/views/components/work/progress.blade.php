@props(['steps', 'current'])

{{-- Where a trip or bill is: the steps done (filled), the one it is at (ringed), the rest (empty).
     $steps = [labels], $current = the index it is at; count($steps) = all done; -1 = off the path.
     A phone cannot fit the row (a bill has nine steps), so it gets a bar and one line of words. --}}
<div class="sm:hidden">
    <div class="flex gap-1" aria-hidden="true">
        @foreach ($steps as $index => $label)
            <span class="h-1.5 flex-1 overflow-hidden rounded-full bg-gray-200 dark:bg-gray-600">
                @if ($index <= $current)
                    <span class="progress-fill block h-full bg-indigo-600" style="--step: {{ $index }}"></span>
                @endif
            </span>
        @endforeach
    </div>
    @if ($current >= count($steps))
        <p class="mt-2 text-xs font-semibold text-indigo-700 dark:text-indigo-300">{{ __('All steps done') }}</p>
    @elseif ($current >= 0)
        <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">
            <span class="font-semibold text-indigo-700 dark:text-indigo-300">{{ __('Step :number of :total', ['number' => $current + 1, 'total' => count($steps)]) }}: {{ __(array_values($steps)[$current]) }}</span>
            @if ($current + 1 < count($steps))
                · {{ __('Next') }}: {{ __(array_values($steps)[$current + 1]) }}
            @endif
        </p>
    @endif
</div>

{{-- py-1.5: room for the current step's pulse, which the sideways scroll would otherwise cut. --}}
<ol class="hidden items-start overflow-x-auto py-1.5 sm:flex">
    @foreach ($steps as $index => $label)
        <li class="relative flex min-w-[5.5rem] flex-1 flex-col items-center text-center" @if ($index === $current) aria-current="step" @endif>
            @if ($index > 0)
                <span class="absolute right-1/2 top-3 h-0.5 w-full bg-gray-200 dark:bg-gray-600" aria-hidden="true">
                    @if ($index <= $current)
                        <span class="progress-fill block h-full bg-indigo-600" style="--step: {{ $index - 1 }}"></span>
                    @endif
                </span>
            @endif
            <span class="relative z-10 flex h-6 w-6 items-center justify-center rounded-full border-2 text-xs {{ $index < $current ? 'border-indigo-600 bg-indigo-600 text-white' : ($index === $current ? 'progress-now border-indigo-600 bg-white ring-4 ring-indigo-100 dark:bg-gray-800 dark:ring-indigo-400/30' : 'border-gray-300 bg-white dark:border-gray-600 dark:bg-gray-800') }}">
                @if ($index < $current) ✓ @endif
            </span>
            <span class="mt-1.5 text-xs {{ $index === $current ? 'font-semibold text-indigo-700 dark:text-indigo-300' : 'text-gray-500 dark:text-gray-400' }}">{{ __($label) }}</span>
        </li>
    @endforeach
</ol>
