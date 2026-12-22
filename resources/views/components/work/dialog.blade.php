@props([
    'name',              // unique on the page
    'title',
    'action',            // where its form posts
    'trigger' => null,   // the words on the button that opens it (default: the title)
    'submit' => null,    // the words on the button that sends it (default: the title)
    'intro' => null,     // one or two sentences: what happens when it is sent
    'variant' => 'secondary',
    'upload' => false,
    'nudgeOnFile' => false, // the send button hops once a file is picked (a file that is the point of the form)
    'dismiss' => null,   // the words on the button that closes it (default: Cancel)
    'part' => 'both',    // 'trigger' or 'modal' draws only that half: a button inside a sticky bar, its modal outside it
])

{{-- A button that opens a form in a modal (Decline, Disapprove, Send invoice ...). The slot is the fields.
     When the server refuses the form, the page comes back with the dialog open (`_dialog`). The unsaved
     prompt covers it like every modal. --}}
@if ($part !== 'modal')
    <x-work.button type="button" :variant="$variant" aria-haspopup="dialog" x-on:click="$dispatch('open-modal', '{{ $name }}')" {{ $attributes }}>{{ $trigger ?? $title }}</x-work.button>
@endif

@if ($part !== 'trigger')
<x-ui.modal :name="$name" size="lg" :show="old('_dialog') === $name">
    <form method="POST" action="{{ $action }}" @if ($upload) enctype="multipart/form-data" @endif
          x-bind:inert="! show" data-work-dialog class="whitespace-normal text-left font-normal">
        @csrf
        <input type="hidden" name="_dialog" value="{{ $name }}">

        <div class="flex items-center justify-between gap-3 border-b border-gray-100 px-6 py-4 dark:border-gray-700">
            <h3 class="text-lg font-semibold text-gray-900 dark:text-white">{{ $title }}</h3>
            <button type="button" x-on:click="show = false"
                    class="rounded-full border border-gray-200 p-2.5 text-gray-500 transition hover:bg-gray-100 hover:text-gray-900 focus:outline-none focus:ring-4 focus:ring-gray-200 dark:border-gray-600 dark:text-gray-400 dark:hover:bg-gray-700 dark:hover:text-white">
                <span class="sr-only">{{ __('Close') }}</span>
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 6L6 18M6 6l12 12" /></svg>
            </button>
        </div>

        <div data-dialog-body class="space-y-4 p-6">
            @if ($intro)
                <p class="text-sm text-gray-600 dark:text-gray-300">{{ $intro }}</p>
            @endif

            @if (old('_dialog') === $name)
                <x-work.errors />
            @endif

            {{ $slot }}
        </div>

        <div class="flex flex-wrap justify-end gap-3 border-t border-gray-100 px-6 py-4 dark:border-gray-700">
            <x-work.button type="button" variant="secondary" x-on:click="show = false">{{ $dismiss ?? __('Cancel') }}</x-work.button>
            @if ($upload)
                {{-- While the pictures are made smaller and sent, the button spins (app.css) and its words change (aria-busy is set by ui/work.js). --}}
                <x-work.button class="group" :variant="$variant === 'danger' ? 'danger-solid' : 'primary'" :data-nudge-on-file="$nudgeOnFile ? 'true' : null">
                    <span class="group-aria-busy:hidden">{{ $submit ?? $title }}</span>
                    <span class="hidden group-aria-busy:inline">{{ __('Uploading…') }}</span>
                </x-work.button>
            @else
                <x-work.button :variant="$variant === 'danger' ? 'danger-solid' : 'primary'" :data-nudge-on-file="$nudgeOnFile ? 'true' : null">{{ $submit ?? $title }}</x-work.button>
            @endif
        </div>
    </form>
</x-ui.modal>
@endif
