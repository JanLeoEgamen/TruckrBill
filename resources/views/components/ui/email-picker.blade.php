{{--
    Email picker: a text box with a searchable list under it. Typing narrows the list (by
    name or address) and a pick fills the box; an address that is not in the list can still
    be typed, so the list is a suggestion and never a limit.

    The box is a normal input that posts under `name`, so the form needs no script of its own.

    Props:
      id           - id of the input, so a label can point at it
      name         - form field name
      items        - the suggestions: [{email, name, note, pending}, ...]
      value        - what the box starts with (the old input after a refused save)
      placeholder  - text in the empty box
      emptyText    - shown when the typing matches no suggestion
--}}
@props([
    'id',
    'name' => 'email',
    'items' => [],
    'value' => '',
    'placeholder' => null,
    'emptyText' => null,
])

@php
    $placeholder = $placeholder ?? __('Search or type an email address');
    $emptyText = $emptyText ?? __('No saved address matches. Press Send invite to use what you typed.');
@endphp

<div
    x-data="{
        open: false,
        text: @js((string) $value),
        items: @js(array_values($items)),
        active: -1,

        get matches() {
            const needle = this.text.trim().toLowerCase();

            return needle === ''
                ? this.items
                : this.items.filter((item) => (item.name + ' ' + item.email + ' ' + item.note).toLowerCase().includes(needle));
        },

        pick(item) {
            this.text = item.email;
            this.open = false;
            this.active = -1;
        },

        // Arrow keys walk the list, Enter picks the highlighted row (and only then: with no
        // highlight Enter sends the form as usual).
        move(step) {
            this.open = true;

            if (this.matches.length === 0) {
                return;
            }

            this.active = (this.active + step + this.matches.length) % this.matches.length;
            this.$nextTick(() => this.$refs.list.querySelector('[data-active]')?.scrollIntoView({ block: 'nearest' }));
        },

        choose(event) {
            if (this.open && this.active >= 0 && this.matches[this.active]) {
                event.preventDefault();
                this.pick(this.matches[this.active]);
            }
        },
    }"
    x-on:click.outside="open = false"
    x-on:keydown.escape="open = false"
    data-email-picker
    class="relative"
>
    <input type="email" id="{{ $id }}" name="{{ $name }}" required maxlength="255" autocomplete="off"
           x-model="text"
           x-on:focus="open = true"
           x-on:input="open = true; active = -1"
           x-on:keydown.arrow-down.prevent="move(1)"
           x-on:keydown.arrow-up.prevent="move(-1)"
           x-on:keydown.enter="choose($event)"
           role="combobox" aria-autocomplete="list" aria-haspopup="listbox"
           x-bind:aria-expanded="open ? 'true' : 'false'"
           placeholder="{{ $placeholder }}"
           class="work-input pr-10">

    <svg class="pointer-events-none absolute right-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400 transition-transform duration-200"
         x-bind:class="open && 'rotate-180'" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="m6 9 6 6 6-6" />
    </svg>

    <div x-show="open" x-cloak x-ref="list" role="listbox"
         class="animate-pop absolute left-0 right-0 z-30 mt-1 max-h-60 overflow-y-auto rounded-lg border border-gray-200 bg-white p-1 shadow-lg dark:border-gray-600 dark:bg-gray-800">
        <template x-for="(item, index) in matches" x-bind:key="item.email">
            <button type="button" role="option"
                    x-on:click="pick(item)"
                    x-on:mouseenter="active = index"
                    x-bind:data-active="index === active ? '' : null"
                    x-bind:aria-selected="index === active ? 'true' : 'false'"
                    x-bind:class="index === active ? 'bg-gray-100 dark:bg-gray-700' : ''"
                    class="flex w-full items-center gap-3 rounded-md px-3 py-2 text-left text-sm transition hover:bg-gray-50 dark:hover:bg-gray-700/60">
                <span class="min-w-0 flex-1">
                    <span class="block truncate font-medium text-gray-900 dark:text-white" x-text="item.name"></span>
                    <span class="block truncate text-gray-500 dark:text-gray-400" x-text="item.email"></span>
                </span>
                <span class="shrink-0 text-xs text-gray-500 dark:text-gray-400" x-text="item.pending ? @js(__('Invited')) : item.note"></span>
            </button>
        </template>

        <p x-show="matches.length === 0" class="px-3 py-2 text-sm text-gray-500 dark:text-gray-400">{{ $emptyText }}</p>
    </div>
</div>
