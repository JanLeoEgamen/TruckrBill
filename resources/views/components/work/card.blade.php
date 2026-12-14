@props(['title' => null])

{{-- The white panel of the work pages (trips, bills). Its edge is the shadow's ring: no border of its own. --}}
<section {{ $attributes->class('rounded-2xl bg-white p-5 shadow-card dark:bg-gray-800') }}>
    @if ($title)
        <h3 class="mb-3 text-sm font-semibold text-gray-900 dark:text-white">{{ $title }}</h3>
    @endif

    {{ $slot }}
</section>
