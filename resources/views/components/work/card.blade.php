@props(['title' => null])

{{-- The white panel of the work pages (trips, bills). --}}
<section {{ $attributes->class('rounded-2xl border border-gray-200 bg-white p-5 shadow-card dark:border-gray-700 dark:bg-gray-800') }}>
    @if ($title)
        <h3 class="mb-3 text-sm font-semibold text-gray-900 dark:text-white">{{ $title }}</h3>
    @endif

    {{ $slot }}
</section>
