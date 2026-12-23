@props([
    'title' => null,
    'description' => null,
    'detail' => null,
])

{{-- A group of fields inside a panel's card. Without a title it is just a block of fields.
     A titled one gets an id: settings.js lists those as "Jump to" chips on a long tab and the search matches on its title. --}}
<section {{ $attributes->class(['scroll-mt-24 px-5 py-5 sm:px-6']) }} data-settings-section @if ($title) id="section-{{ \Illuminate\Support\Str::slug($title) }}" @endif>
    @if ($title)
        <div class="mb-2" data-section-head>
            <div class="flex items-center gap-1.5">
                <h4 class="text-base font-semibold tracking-tight text-gray-900 dark:text-white">{{ $title }}</h4>
                @if ($detail)
                    <x-ui.info-tip :text="$detail" :label="__('About :setting', ['setting' => $title])" />
                @endif
            </div>
            @if ($description)
                <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">{{ $description }}</p>
            @endif
        </div>
    @endif

    <div class="divide-y divide-gray-100 dark:divide-gray-700/70">
        {{ $slot }}
    </div>
</section>
