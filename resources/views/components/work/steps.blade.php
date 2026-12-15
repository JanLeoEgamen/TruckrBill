@props(['items'])

{{-- Numbered instructions: what to do, in order. --}}
<ol {{ $attributes->class('space-y-2 text-sm text-gray-600 dark:text-gray-300') }}>
    @foreach (array_values(array_filter($items)) as $index => $item)
        <li class="flex items-start gap-3">
            <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-indigo-100 text-xs font-bold tabular-nums text-indigo-800 dark:bg-indigo-400/20 dark:text-indigo-200">{{ $index + 1 }}</span>
            <span class="min-w-0 pt-0.5">{{ $item }}</span>
        </li>
    @endforeach
</ol>
