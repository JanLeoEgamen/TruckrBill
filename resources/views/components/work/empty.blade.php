@props(['message', 'icon' => 'trips'])

{{-- A list with nothing in it. The slot is for a way out, such as "Show all". --}}
<div {{ $attributes->class('flex animate-fade-up flex-col items-center gap-3 rounded-2xl bg-white px-6 py-12 text-center shadow-card dark:bg-gray-800') }}>
    <span class="flex h-14 w-14 items-center justify-center rounded-full bg-indigo-100 text-indigo-700 dark:bg-indigo-400/10 dark:text-indigo-300">
        <x-ui.nav-icon :name="$icon" class="h-7 w-7" />
    </span>
    <p class="text-sm text-gray-500 dark:text-gray-400">{{ $message }}</p>
    {{ $slot }}
</div>
