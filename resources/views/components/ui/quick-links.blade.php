@props(['id'])

{{--
    The global page search ("quick links"): type a page's name and jump to it (permission `view quick-links`).
    Arrows move, Enter opens, Ctrl+K / Cmd+K focuses the desktop one.

    The list (name, icon, group) is read from the sidebar, which already holds only the pages this person may
    open, so there is no second list to keep in step. Rendered twice: the desktop top bar and, for phones,
    the sidebar drawer, so the ids come from the `id` prop.
--}}
<div data-quick-links
     x-data="{
         q: '',
         show: false,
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
             this.$refs.input.blur();
         },
     }"
     x-init="links = [...document.querySelectorAll('#app-sidebar nav a.sidebar-link')].map((a) => ({
         label: a.title,
         href: a.href,
         icon: a.querySelector('svg')?.outerHTML ?? '',
         group: a.closest('[data-title]')?.dataset.title ?? '',
     }))"
     @click.outside="show = false"
     @focusout="if (! $el.contains($event.relatedTarget)) show = false"
     @keydown.escape="show = false"
     @if ($id === 'desktop')
         @keydown.window="if (($event.ctrlKey || $event.metaKey) && $event.key?.toLowerCase() === 'k' && $refs.input.offsetParent) { $event.preventDefault(); $refs.input.focus(); show = true; }"
     @endif
     {{ $attributes->merge(['class' => 'relative']) }}>
    {{-- Enter clicks the highlighted result, so it goes through soft navigation like a mouse click. --}}
    <form role="search" class="relative" @submit.prevent="$refs.list.querySelectorAll('a')[active]?.click()">
        <label for="{{ $id }}-quick-links" class="sr-only">{{ __('Search pages') }}</label>
        <svg class="pointer-events-none absolute inset-y-0 left-3.5 my-auto h-4 w-4 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m21 21-4.35-4.35M17 10.5a6.5 6.5 0 1 1-13 0 6.5 6.5 0 0 1 13 0Z" /></svg>
        <input type="search" id="{{ $id }}-quick-links" x-ref="input" x-model="q"
               @focus="show = true" @input="show = true; active = 0"
               @keydown.down.prevent="move(1)" @keydown.up.prevent="move(-1)"
               role="combobox" aria-autocomplete="list" aria-controls="{{ $id }}-quick-links-list"
               :aria-expanded="show.toString()"
               :aria-activedescendant="show && matches.length ? '{{ $id }}-quick-link-' + active : null"
               placeholder="{{ __('Search pages…') }}" autocomplete="off"
               class="block h-10 w-full rounded-full border border-gray-200 bg-white pl-10 text-base text-gray-900 shadow-sm placeholder:text-gray-400 focus:border-indigo-500 focus:ring-indigo-500 dark:border-gray-600 dark:bg-gray-800 dark:text-white lg:text-sm {{ $id === 'desktop' ? 'pr-20' : 'pr-4' }}">
        @if ($id === 'desktop')
            <kbd x-show="! q" x-text="mac ? '⌘ K' : 'Ctrl K'" aria-hidden="true"
                 class="pointer-events-none absolute inset-y-0 right-2.5 my-auto h-fit rounded-full border border-gray-200 bg-gray-50 px-2 py-0.5 font-sans text-[11px] font-medium text-gray-500 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-300"></kbd>
        @endif
    </form>

    {{-- mousedown.prevent: Safari does not focus a clicked link, so the focusout above would close
         the list before the click lands. --}}
    <div x-show="show" x-cloak @mousedown.prevent
         class="absolute inset-x-0 z-40 mt-2 animate-pop overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-card-lift dark:border-gray-700 dark:bg-gray-800">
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
                            <span x-show="link.group" x-text="link.group" class="block truncate text-xs text-gray-500 dark:text-gray-400"></span>
                        </span>
                        <span x-show="index === active" aria-hidden="true" class="pr-1 text-sm text-gray-400">↵</span>
                    </a>
                </li>
            </template>
        </ul>
        <p x-show="! matches.length" role="status" class="px-4 pb-4 pt-2 text-center text-sm text-gray-500 dark:text-gray-400">{{ __('No page found.') }}</p>
    </div>
</div>
