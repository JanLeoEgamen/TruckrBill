@props([
    'id',
    'title',
    'description' => null,
    'active' => false,
    'cards' => false,
])

{{--
    One tab of System Configuration. Every panel stays inside the ONE form (a hidden panel is
    only `hidden`, never disabled), so Save sends all of them; settings.js shows one at a time.

        id           the tab name (also the URL hash: #notifications)
        title        the panel's heading
        description  one line under it
        active       the panel drawn first (the others start hidden)
        cards        the slot is several cards (<x-settings.card>s with a heading, or collapsible
                     blocks that are cards themselves) instead of one card of sections;
                     "compact" puts them closer together

    Each <x-settings.section> is its own card (one container per category), with a gap between them.
--}}
<div id="settings-panel-{{ $id }}" data-settings-panel="{{ $id }}" role="tabpanel" aria-labelledby="settings-tab-{{ $id }}"
     tabindex="-1" @class(['focus:outline-none', 'hidden' => ! $active])>
    <div class="mb-4">
        <h3 class="text-lg font-semibold tracking-tight text-gray-900 dark:text-white">{{ $title }}</h3>
        @if ($description)
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ $description }}</p>
        @endif
    </div>

    @if ($cards)
        {{-- `cards="compact"` = closer together, for cards that are only a folded header each. --}}
        <div @class(['space-y-8' => $cards !== 'compact', 'space-y-4' => $cards === 'compact'])>
            {{ $slot }}
        </div>
    @else
        {{-- One container per category: each <x-settings.section> that is a direct child becomes its own card. --}}
        <div class="space-y-5 [&>section]:rounded-2xl [&>section]:border [&>section]:border-gray-200 [&>section]:bg-white [&>section]:shadow-card dark:[&>section]:border-gray-700 dark:[&>section]:bg-gray-800">
            {{ $slot }}
        </div>
    @endif
</div>
