<x-app-layout>
    @php
        // A Master Data list has the tabs; a standalone list (the tax codes) does not.
        $tabs = array_key_exists($type, config('masterlists.types')) ? config('masterlists.types') : [];
        $listed = array_filter($definition['fields'], fn (array $field) => $field['list'] ?? false);
        $columns = [];

        foreach ($listed as $name => $field) {
            $columns[] = ['data' => isset($field['from']) ? $name . '_label' : $name, 'type' => $field['type']];
        }

        $th = 'border-b border-gray-100 bg-transparent px-4 py-3 text-left text-[11px] font-semibold uppercase tracking-wider text-gray-500 whitespace-nowrap dark:border-gray-700 dark:text-gray-400';
        $cancelButton = 'rounded-full border border-gray-200 bg-white px-5 py-2.5 text-sm font-medium text-gray-700 transition hover:bg-gray-50 focus:outline-none focus:ring-4 focus:ring-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200';
        $singular = $definition['singular'];

        // The toolbar's Sort: the way to sort on a phone, which shows no header row. Column 0 is "#".
        $sorts = [];

        foreach (array_values($listed) as $index => $field) {
            $sorts[] = [__($field['column'] ?? $field['label']), $index + 1, 'asc'];
        }
    @endphp

    <x-slot name="header">
        <x-page-header title="{{ __($definition['title']) }}"
                       :action-label="$canEdit ? __('Add :record', ['record' => mb_strtolower($singular)]) : null"
                       :action-id="$canEdit ? 'create-record' : null">
            @if ($canEdit && $type === 'stores')
                <x-work.button type="button" variant="secondary" id="sync-stores">{{ __('Sync') }}</x-work.button>
            @endif
            @if ($canEdit && isset($definition['import']))
                <x-work.button type="button" variant="secondary" id="import-records">{{ __('Import') }}</x-work.button>
            @endif
        </x-page-header>
    </x-slot>

    {{-- The panel of the lists, and at its right the list itself. --}}
    <div class="shell-width mx-auto w-full max-w-7xl px-4 py-6 sm:px-6 lg:px-8">
        <div class="grid items-start gap-5 {{ $tabs ? 'xl:grid-cols-[12rem_minmax(0,1fr)]' : '' }}">
        {{-- One set of links: a row of pills above the list, and from xl a panel beside it that stays in
             sight while a long list scrolls. --}}
        @if ($tabs)
            <nav data-soft-nav data-tabs="master-data" aria-label="{{ __('Master data') }}"
                 class="flex flex-wrap gap-2 xl:sticky xl:top-24 xl:block xl:space-y-0.5 xl:rounded-2xl xl:bg-white xl:p-2 xl:shadow-card xl:dark:bg-gray-800">
                <h3 class="hidden px-2.5 pb-1 pt-1 text-[11px] font-semibold uppercase tracking-wider text-gray-500 xl:block dark:text-gray-400">{{ __('Master Data') }}</h3>
                @foreach ($tabs as $slug => $other)
                    <a href="{{ route($slug . '.index') }}" @if ($slug === $type) aria-current="page" @endif
                       class="flex items-center gap-2 rounded-full border px-3 py-1.5 text-[13px] font-medium transition focus:outline-none focus-visible:ring-4 focus-visible:ring-indigo-200 xl:min-h-9 xl:gap-2.5 xl:rounded-lg xl:px-2.5 {{ $slug === $type ? 'border-accent bg-accent text-accent-on' : 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50 xl:border-transparent xl:bg-transparent xl:text-gray-700 xl:hover:bg-gray-100 xl:hover:text-gray-900 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300 xl:dark:border-transparent xl:dark:bg-transparent xl:dark:text-gray-200 xl:dark:hover:bg-gray-700' }}">
                        <x-ui.nav-icon :name="$slug" class="h-4 w-4" />
                        <span class="min-w-0 truncate">{{ __($other['title']) }}</span>
                    </a>
                @endforeach
            </nav>
        @endif

        <div class="min-w-0 space-y-4" @if ($tabs) data-tab-body @endif>
        @isset($definition['hint'])
            <p class="text-sm text-gray-500 dark:text-gray-400">{{ __($definition['hint']) }}</p>
        @endisset

        <div class="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-card dark:border-gray-700 dark:bg-gray-800">
            <x-ui.table-toolbar :export-title="__($definition['title'])" :sorts="$sorts">
                @foreach ($filters as $name => $filter)
                    <x-ui.filter-field :label="__($filter['label'])">
                        <select data-filter="{{ $name }}" class="work-input pr-10">
                            <option value="">{{ __('All') }}</option>
                            @foreach ($filter['options'] as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </x-ui.filter-field>
                @endforeach
            </x-ui.table-toolbar>

            <div class="overflow-x-auto">
            <table id="masterlist-table" data-endpoint="{{ route($type . '.index') }}" data-paged="{{ $paged ? '1' : '0' }}" data-fields='@json($columns)'
                   class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                <thead class="bg-gray-50/70 dark:bg-gray-900/40">
                    <tr>
                        <th scope="col" data-no-export class="{{ $th }} w-12">#</th>
                        @foreach ($listed as $field)
                            <th scope="col" class="{{ $th }}">{{ __($field['column'] ?? $field['label']) }}</th>
                        @endforeach
                        <th scope="col" data-no-export class="{{ $th }} text-right">{{ __('Actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 bg-white dark:divide-gray-700 dark:bg-gray-800"></tbody>
            </table>
            </div>
        </div>
        </div>
        </div>
    </div>

    @if ($canEdit)
        @foreach (['create' => __('Add :record', ['record' => mb_strtolower($singular)]), 'edit' => __('Edit :record', ['record' => mb_strtolower($singular)])] as $mode => $heading)
            <x-ui.drawer name="{{ $mode }}-record-drawer" placement="right" size="lg">
                <div class="flex items-center justify-between border-b border-gray-100 px-6 py-4 dark:border-gray-700">
                    <h3 class="text-lg font-semibold text-gray-900 dark:text-white">{{ $heading }}</h3>
                    <button type="button" class="rounded-full border border-gray-200 p-2.5 text-gray-500 transition hover:bg-gray-100 dark:border-gray-600 dark:text-gray-400 dark:hover:bg-gray-700" x-on:click="show = false">
                        <span class="sr-only">{{ __('Close') }}</span>
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 6L6 18M6 6l12 12" /></svg>
                    </button>
                </div>

                <div class="flex-1 overflow-y-auto p-6">
                    <div id="{{ $mode }}-record-errors" class="mb-4 hidden rounded-lg bg-red-50 p-3 text-sm text-red-700 dark:bg-red-900/30 dark:text-red-300"></div>

                    <form id="{{ $mode }}-record-form" method="POST" action="{{ route($type . '.store') }}" data-drawer="{{ $mode }}-record-drawer"
                          data-confirm-title="{{ $mode === 'create' ? __('Confirm add') : __('Confirm changes') }}"
                          data-confirm-message="{{ $mode === 'create' ? __('Add this record?') : __('Save the changes to this record?') }}"
                          data-confirm-label="{{ $mode === 'create' ? __('Add') : __('Save') }}"
                          class="space-y-4">
                        @csrf
                        @if ($mode === 'edit')
                            <input type="hidden" name="_method" value="PUT">
                        @endif

                        @foreach ($definition['fields'] as $name => $field)
                            @php($required = str_contains($field['rules'], 'required'))
                            <div>
                                <label for="{{ $mode }}-{{ $name }}" class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300">{{ __($field['label']) }}</label>
                                @if ($field['type'] === 'select')
                                    <select name="{{ $name }}" id="{{ $mode }}-{{ $name }}" @required($required) class="work-input pr-10">
                                        <option value="">{{ __('Choose…') }}</option>
                                        @foreach ($options[$name] as $value => $label)
                                            <option value="{{ $value }}" @selected($mode === 'create' && ($field['default'] ?? null) === $value)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                @else
                                    <input type="{{ $field['type'] }}" name="{{ $name }}" id="{{ $mode }}-{{ $name }}" @required($required)
                                           @if ($field['type'] === 'number') step="any" min="0" @endif autocomplete="off" class="work-input">
                                @endif
                            </div>
                        @endforeach

                        <div class="flex justify-end gap-3 pt-2">
                            <button type="button" class="{{ $cancelButton }}" x-on:click="show = false">{{ __('Cancel') }}</button>
                            <x-work.button>{{ $mode === 'create' ? __('Add') : __('Save') }}</x-work.button>
                        </div>
                    </form>
                </div>
            </x-ui.drawer>
        @endforeach

        @if ($type === 'stores')
            <x-ui.modal name="sync-stores-modal" size="lg">
                <form id="sync-stores-form" method="POST" action="{{ route('stores.sync') }}" class="p-6"
                      data-checking="{{ __('Checking the customer list. This can take a minute.') }}"
                      data-syncing="{{ __('Syncing. Keep this page open.') }}"
                      data-failed="{{ __('The sync did not run. Try again.') }}">
                    @csrf
                    <h3 class="text-lg font-semibold text-gray-900 dark:text-white">{{ __('Sync stores') }}</h3>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ __('Adds new stores from the customer list and updates the ones with the same store code. A blank in the list keeps what the store has, and no store is removed.') }}</p>
                    <div id="sync-stores-errors" class="mt-4 hidden rounded-lg bg-red-50 p-3 text-sm text-red-700 dark:bg-red-900/30 dark:text-red-300"></div>
                    <p id="sync-stores-summary" aria-live="polite" class="mt-4 text-sm leading-6 text-gray-800 dark:text-gray-200"></p>
                    <div class="mt-6 flex justify-end gap-3">
                        <button type="button" class="{{ $cancelButton }}" x-on:click="show = false">{{ __('Cancel') }}</button>
                        <x-work.button id="sync-stores-submit" disabled>{{ __('Confirm sync') }}</x-work.button>
                    </div>
                </form>
            </x-ui.modal>
        @endif

        @isset($definition['import'])
            @include('masterlists.partials.import', ['import' => $definition['import']])
        @endisset

        <x-edit-confirmation-modal />
        <x-delete-confirmation-modal />
    @endif

    @push('scripts')
        <x-page-module name="masterlists" />
    @endpush
</x-app-layout>
