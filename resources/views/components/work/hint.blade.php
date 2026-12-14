@props(['title', 'turn' => false])

{{-- What happens next, in plain words. `turn` = the person reading is the one who has to act. --}}
<div {{ $attributes->class([
    'flex items-start gap-3 rounded-xl border px-4 py-3 text-sm',
    'border-indigo-300 bg-indigo-50 text-gray-800 dark:border-indigo-400/40 dark:bg-indigo-400/10 dark:text-gray-100' => $turn,
    'border-gray-200 bg-gray-50 text-gray-600 dark:border-gray-700 dark:bg-gray-700/30 dark:text-gray-300' => ! $turn,
]) }}>
    <svg class="mt-0.5 h-5 w-5 shrink-0 {{ $turn ? 'text-indigo-600 dark:text-indigo-300' : 'text-gray-400' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        @if ($turn)
            <path d="M5 12h14m-6-6 6 6-6 6" />
        @else
            <circle cx="12" cy="12" r="9" /><path d="M12 11v5m0-8h.01" />
        @endif
    </svg>
    <p class="min-w-0"><strong class="font-semibold text-gray-900 dark:text-white">{{ $title }}</strong> {{ $slot }}</p>
</div>
