@props(['label', 'hint' => null])

{{-- A labelled field of a dialog or the filter panel. --}}
<label {{ $attributes->class('block min-w-0') }}>
    <span class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300">{{ $label }}</span>
    {{ $slot }}
    @if ($hint)
        <span class="mt-1 block text-xs text-gray-500 dark:text-gray-400">{{ $hint }}</span>
    @endif
</label>
