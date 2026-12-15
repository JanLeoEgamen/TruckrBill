@props(['id'])

{{--
    The global page search ("quick links"): type a page's name and jump to it (permission `view quick-links`).
    Arrows move, Enter opens, Ctrl+K / Cmd+K focuses the desktop one.

    The list (name, icon) is read from the sidebar, which already holds only the pages this person may
    open, so there is no second list to keep in step. Rendered twice, so the ids come from the `id` prop:
    `desktop` is the box in the desktop top bar; `phone` is a round search icon in the phone's top bar that
    opens the same box as a layer over the bar (a text box would crowd the buttons beside it).
--}}
<div data-quick-links
     x-data="{
         q: '',
         show: false,
         open: false,
         active: 0,
         links: [],
         mac: /Mac/.test(navigator.platform),
         get matches() {
             const q = this.q.trim().toLowerCase();

             return this.links.filter((link) => link.label.toLowerCase().includes(q));
         },
         move(step) {
             this.show = true;
             this.active = (this.active + step + this.matches.length) % (this.matches.length || 1);
             this.$nextTick(() => this.$refs.list.querySelector('[aria-selected=true]')?.scrollIntoView({ block: 'nearest' }));
         },
         close() {
             this.q = '';
             this.active = 0;
             this.show = false;
             this.open = false;
             this.$refs.input.blur();
         },
     }"
     x-init="links = [...document.querySelectorAll('#app-sidebar nav a.sidebar-link')].map((a) => ({
         label: a.dataset.label,
         href: a.href,
         icon: a.querySelector('svg')?.outerHTML ?? '',
     }))"
     @click.outside="show = false; open = false"
     @focusout="if (! $el.contains($event.relatedTarget)) show = false"
     @keydown.escape="show = false; open = false"
     @if ($id === 'desktop')
         @keydown.window="if (($event.ctrlKey || $event.metaKey) && $event.key?.toLowerCase() === 'k' && $refs.input.offsetParent) { $event.preventDefault(); $refs.input.focus(); show = true; }"
     @endif
     {{ $attributes->merge(['class' => $id === 'desktop' ? 'relative' : '']) }}>
    @if ($id !== 'desktop')
        {{-- Phone: only a round icon in the top bar (the same size as its neighbours). It opens the search
             as a layer over the whole bar, so the bar itself never holds a text box next to four buttons.
             This root is NOT positioned on purpose: the layer anchors to the fixed bar, and the result list
             to the layer. --}}
        <button type="button" data-quick-links-open
                @click="open = true; $nextTick(() => $refs.input.focus())"
                :aria-expanded="open.toString()" aria-controls="{{ $id }}-quick-links-bar"
                title="{{ __('Search pages') }}" aria-label="{{ __('Search pages') }}"
                class="relative inline-flex h-10 w-10 items-center justify-center rounded-full border border-gray-200 bg-white text-gray-500 shadow-sm transition hover:bg-gray-100 hover:text-gray-900 focus:outline-none focus:ring-4 focus:ring-gray-200 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-300 dark:hover:bg-gray-700 dark:hover:text-white dark:focus:ring-gray-700">
            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m21 21-4.35-4.35M17 10.5a6.5 6.5 0 1 1-13 0 6.5 6.5 0 0 1 13 0Z" /></svg>
        </button>
    @endif

    <div @if ($id !== 'desktop')
             id="{{ $id }}-quick-links-bar" x-show="open" x-cloak
             x-transition:enter="transition ease-out duration-150" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100"
             class="absolute inset-0 z-10 flex items-center gap-2 bg-gray-50 px-4 dark:bg-gray-900"
         @else
             class="contents"
         @endif>
    {{-- Enter clicks the highlighted result, so it goes through soft navigation like a mouse click. --}}
    <form role="search" class="relative {{ $id === 'desktop' ? '' : 'min-w-0 flex-1' }}" @submit.prevent="$refs.list.querySelectorAll('a')[active]?.click()">
        <label for="{{ $id }}-quick-links" class="sr-only">{{ __('Search pages') }}</label>
        <svg class="pointer-events-none absolute inset-y-0 left-3.5 my-auto h-4 w-4 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m21 21-4.35-4.35M17 10.5a6.5 6.5 0 1 1-13 0 6.5 6.5 0 0 1 13 0Z" /></svg>
        <input type="search" id="{{ $id }}-quick-links" x-ref="input" x-model="q"
               @focus="show = true" @input="show = true; active = 0"
               @keydown.down.prevent="move(1)" @keydown.up.prevent="move(-1)"
               role="combobox" aria-autocomplete="list" aria-controls="{{ $id }}-quick-links-list"
               :aria-expanded="show.toString()"
               :aria-activedescendant="show && matches.length ? '{{ $id }}-quick-link-' + active : null"
               placeholder="{{ __('Search pages…') }}" autocomplete="off"
               class="block h-10 w-full rounded-full border border-indigo-300 bg-white pl-10 text-base text-gray-900 shadow-sm placeholder:text-gray-400 focus:border-indigo-500 focus:ring-indigo-500 dark:border-gray-600 dark:bg-gray-800 dark:text-white lg:text-sm {{ $id === 'desktop' ? 'pr-20' : 'pr-4 [&::-webkit-search-cancel-button]:appearance-none' }}">
        @if ($id === 'desktop')
            <kbd x-show="! q" x-text="mac ? '⌘ K' : 'Ctrl K'" aria-hidden="true"
                 class="pointer-events-none absolute inset-y-0 right-2.5 my-auto h-fit rounded-full border border-gray-200 bg-gray-50 px-2 py-0.5 font-sans text-[11px] font-medium text-gray-500 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-300"></kbd>
        @endif
    </form>

    @if ($id !== 'desktop')
        {{-- A quiet gray control: it only closes the layer. --}}
        <button type="button" @click="close()" title="{{ __('Close search') }}" aria-label="{{ __('Close search') }}"
                class="inline-flex h-10 w-10 flex-shrink-0 items-center justify-center rounded-full border border-gray-200 bg-white text-gray-500 shadow-sm transition hover:bg-gray-100 hover:text-gray-900 focus:outline-none focus:ring-4 focus:ring-gray-200 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-300 dark:hover:bg-gray-700 dark:hover:text-white dark:focus:ring-gray-700">
            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18" /></svg>
        </button>
    @endif

    {{-- mousedown.prevent: Safari does not focus a clicked link, so the focusout above would close
         the list before the click lands. --}}
    <div x-show="show" x-cloak @mousedown.prevent
         x-transition:leave="transition ease-in duration-150" x-transition:leave-start="opacity-100 scale-100" x-transition:leave-end="opacity-0 scale-95"
         class="absolute z-40 mt-2 animate-pop overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-card-lift dark:border-gray-700 dark:bg-gray-800 {{ $id === 'desktop' ? 'inset-x-0' : 'inset-x-4 top-full' }}">
        <ul id="{{ $id }}-quick-links-list" x-ref="list" data-soft-nav role="listbox" aria-label="{{ __('Pages') }}"
            class="sidebar-scroll max-h-[min(22rem,60vh)] space-y-0.5 overflow-y-auto p-2">
            <template x-for="(link, index) in matches" :key="link.href">
                <li role="presentation">
                    <a :href="link.href" :id="'{{ $id }}-quick-link-' + index" role="option" :aria-selected="(index === active).toString()"
                       @mousemove="active = index" @focus="active = index" @click="close()"
                       :class="{ 'bg-gray-100 dark:bg-gray-700': index === active }"
                       class="flex items-center gap-3 rounded-xl px-2 py-1.5 focus:outline-none">
                        <span x-html="link.icon" aria-hidden="true"
                              :class="index === active ? 'bg-accent text-accent-on' : 'bg-gray-100 text-gray-500 dark:bg-gray-700 dark:text-gray-300'"
                              class="flex h-8 w-8 flex-shrink-0 items-center justify-center rounded-lg [&>svg]:h-4 [&>svg]:w-4"></span>
                        <span class="min-w-0 flex-1">
                            <span data-label x-text="link.label" class="block truncate text-sm font-medium text-gray-800 dark:text-gray-100"></span>
                        </span>
                        <span x-show="index === active" aria-hidden="true" class="pr-1 text-sm text-gray-400">↵</span>
                    </a>
                </li>
            </template>
        </ul>
        <p x-show="! matches.length" role="status" class="px-4 pb-4 pt-2 text-center text-sm text-gray-500 dark:text-gray-400">{{ __('No page found.') }}</p>
    </div>
    </div>
</div>
