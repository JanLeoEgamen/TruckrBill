@props(['variant' => 'primary', 'href' => null])

@php
    // 44px tall everywhere: truckers and depot staff press these on a phone.
    $base = 'inline-flex min-h-11 items-center justify-center gap-2 rounded-full border px-5 text-sm font-semibold transition focus:outline-none focus:ring-4 focus:ring-indigo-200 disabled:opacity-50 dark:focus:ring-gray-600 ';
    $look = match ($variant) {
        'secondary' => 'border-gray-300 bg-white text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 dark:hover:bg-gray-600',
        'danger' => 'border-red-300 bg-white text-red-600 hover:bg-red-50 dark:border-red-900 dark:bg-gray-800 dark:text-red-400 dark:hover:bg-red-900/30',
        // The button that really does it, inside a dialog.
        'danger-solid' => 'border-transparent bg-red-600 text-white shadow-sm hover:bg-red-700',
        default => 'border-transparent bg-indigo-600 text-white shadow-sm hover:bg-indigo-700',
    };
@endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes->class($base . $look) }}>{{ $slot }}</a>
@else
    <button {{ $attributes->merge(['type' => 'submit'])->class($base . $look) }}>{{ $slot }}</button>
@endif
