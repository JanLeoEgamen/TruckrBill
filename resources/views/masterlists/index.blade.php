<x-app-layout>
    @php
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

        // The search box names what it looks through: the first three words-and-names columns
        // (amounts and dates are searched too, but nobody types "price" into a search).
        $searchable = [];

        foreach ($listed as $field) {
            if (! in_array($field['type'], ['number', 'date'], true)) {
                $searchable[] = mb_strtolower(__($field['column'] ?? $field['label']));
            }
        }

        $searchable = array_slice($searchable, 0, 3);
        $last = array_pop($searchable);
        $searchHint = __('Search') . ' ' . ($searchable === [] ? $last : implode(', ', $searchable) . ' ' . __('or') . ' ' . $last) . '…';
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

    {{-- The lists are links of the sidebar's Master Data group (layouts/navigation). --}}
    <div class="shell-width mx-auto w-full max-w-7xl px-4 py-6 sm:px-6 lg:px-8">
        <div class="min-w-0 space-y-4">
        @isset($definition['hint'])
            <p class="text-sm text-gray-500 dark:text-gray-400">{{ __($definition['hint']) }}</p>
        @endisset

        {{-- Stores and depots: how many are not on the map yet; the Map pin filter below lists them. --}}
        @if ($pinCounts && $pinCounts[1] > 0)
            <p class="text-sm text-gray-500 dark:text-gray-400">
                {{ __(':missing of :total have no map pin yet.', ['missing' => number_format($pinCounts[1]), 'total' => number_format($pinCounts[0])]) }}
                {{ __('Choose No pin under Map pin in the filters to see them.') }}
            </p>
        @endif

        <div class="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-card dark:border-gray-700 dark:bg-gray-800">
            <x-ui.table-toolbar :export-title="__($definition['title'])" :sorts="$sorts" :placeholder="$searchHint">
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

    @if ($definition['history'] ?? false)
        <x-ui.drawer name="rate-history-drawer" placement="right" size="lg">
            <div class="flex items-center justify-between border-b border-gray-100 px-6 py-4 dark:border-gray-700">
                <h3 class="text-lg font-semibold text-gray-900 dark:text-white">{{ __(':record history', ['record' => $singular]) }}</h3>
                <button type="button" class="rounded-full border border-gray-200 p-2.5 text-gray-500 transition hover:bg-gray-100 dark:border-gray-600 dark:text-gray-400 dark:hover:bg-gray-700" x-on:click="show = false">
                    <span class="sr-only">{{ __('Close') }}</span>
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 6L6 18M6 6l12 12" /></svg>
                </button>
            </div>

            <div class="flex-1 overflow-y-auto p-6">
                <dl class="grid grid-cols-2 gap-x-4 gap-y-5">
                    @foreach (array_values($listed) as $index => $field)
                        <div>
                            <dt class="text-[11px] font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ __($field['column'] ?? $field['label']) }}</dt>
                            <dd data-history-field="{{ $columns[$index]['data'] }}" data-type="{{ $field['type'] }}" class="mt-1 text-sm text-gray-900 dark:text-white"></dd>
                        </div>
                    @endforeach
                    <div class="col-span-2 border-t border-gray-100 pt-5 dark:border-gray-700">
                        <dt class="text-[11px] font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ __('Price history') }}</dt>
                        <dd class="mt-2">
                            <ul id="rate-history-list" class="divide-y divide-gray-100 rounded-lg border border-gray-200 text-sm tabular-nums dark:divide-gray-700 dark:border-gray-700"
                                data-current="{{ __('In effect') }}" data-upcoming="{{ __('Starts later') }}" data-from="{{ __('From') }}"
                                data-added="{{ __('added') }}" data-loading="{{ __('Loading…') }}"
                                data-edit="{{ __('Edit') }}" data-delete="{{ __('Delete') }}"></ul>
                        </dd>
                    </div>
                </dl>
            </div>

            <div class="flex justify-end gap-3 border-t border-gray-100 px-6 py-4 dark:border-gray-700">
                <button type="button" class="{{ $cancelButton }}" x-on:click="show = false">{{ __('Close') }}</button>
            </div>
        </x-ui.drawer>
    @endif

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
                                           @if ($field['type'] === 'number') step="any" min="{{ $field['min'] ?? 0 }}" @isset($field['max']) max="{{ $field['max'] }}" @endisset @endif autocomplete="off" class="work-input">
                                @endif
                                @if ($mode === 'edit' && $name === 'contact_email' && in_array($type, ['truckers', 'internal-truckers'], true))
                                    {{-- Pending invites of this company, as on the Users page. Filled and shown by masterlists.js for a row whose Edit button carries data-invites-url (create users). --}}
                                    <section id="edit-account-invite" hidden class="mt-2"
                                             data-copied="{{ __('Invite link copied.') }}" data-need-email="{{ __('Type an email address first.') }}"
                                             data-loading="{{ __('Loading...') }}" data-empty="{{ __('No pending invites.') }}" data-load-error="{{ __('Unable to load the pending invites.') }}">
                                        {{-- One press: invite the address in the box above. --}}
                                        <div class="flex items-center justify-between gap-2">
                                            <p data-invite-quick-label class="min-w-0 truncate text-xs text-gray-500 dark:text-gray-400" data-default="{{ __('The contact email is the default account owner of this company.') }}" data-prefix="{{ __('Account owner:') }}"></p>
                                            <button type="button" data-invite-action="email" data-invite-quick class="shrink-0 rounded-full bg-indigo-600 px-3 py-1.5 text-xs font-medium text-white transition hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-indigo-300 disabled:opacity-60">{{ __('Send invite') }}</button>
                                        </div>

                                        <div class="mt-4 border-t border-gray-200 pt-4 dark:border-gray-700">
                                        <div class="flex items-center justify-between gap-2">
                                            <h4 class="text-sm font-semibold text-gray-900 dark:text-white">{{ __('Pending invites') }}</h4>
                                            <button type="button" data-invite-add class="rounded-full bg-indigo-600 px-3 py-1.5 text-xs font-medium text-white transition hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-indigo-300">{{ __('Add email') }}</button>
                                        </div>

                                        {{-- Opened by Add email. No name on the box: it is sent by script, never saved with the company. --}}
                                        <div data-invite-form hidden class="mt-3 space-y-2 rounded-xl border border-gray-200 p-3 dark:border-gray-600">
                                            <p class="text-xs font-medium text-gray-700 dark:text-gray-300">{{ __('Email address') }}</p>
                                            <input type="email" data-invite-email aria-label="{{ __('Email address') }}" maxlength="255" autocomplete="off" placeholder="{{ __('name@example.com') }}" class="work-input">
                                            <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('They sign in for this company only. A link works once and expires in :days days; inviting an address again replaces its link.', ['days' => \App\Models\Invitation::DAYS]) }}</p>
                                            <div class="flex flex-wrap gap-2">
                                                <button type="button" data-invite-action="email" class="rounded-full bg-indigo-600 px-3 py-1.5 text-xs font-medium text-white transition hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-indigo-300 disabled:opacity-60">{{ __('Send invite') }}</button>
                                                <button type="button" data-invite-action="link" class="rounded-full border border-gray-300 px-3 py-1.5 text-xs font-medium text-indigo-600 transition hover:bg-indigo-50 focus:outline-none focus:ring-2 focus:ring-indigo-300 disabled:opacity-60 dark:border-gray-500 dark:text-indigo-400 dark:hover:bg-indigo-900/30">{{ __('Copy link') }}</button>
                                                <button type="button" data-invite-close class="rounded-full border border-gray-200 px-3 py-1.5 text-xs font-medium text-gray-600 transition hover:bg-gray-100 focus:outline-none focus:ring-2 focus:ring-gray-300 dark:border-gray-600 dark:text-gray-300 dark:hover:bg-gray-700">{{ __('Cancel') }}</button>
                                            </div>
                                            <input type="text" readonly hidden data-invite-link aria-label="{{ __('Invite link') }}" class="work-input text-xs [&[hidden]]:hidden" onfocus="this.select()">
                                        </div>

                                        <p data-invite-status role="status" class="mt-2 text-xs text-gray-500 dark:text-gray-400"></p>
                                        <ul data-invite-list class="mt-1 divide-y divide-gray-100 dark:divide-gray-700"></ul>

                                        <template data-invite-row>
                                            <li class="flex flex-wrap items-center justify-between gap-2 py-3">
                                                <div class="min-w-0">
                                                    <p data-field="email" class="break-all text-sm font-medium text-gray-900 dark:text-white"></p>
                                                    <p data-field="details" class="text-xs text-gray-500 dark:text-gray-400"></p>
                                                </div>
                                                <div class="flex gap-2">
                                                    <button type="button" data-pending-action="resend" class="rounded-full border border-gray-300 px-3 py-1.5 text-xs font-medium text-indigo-600 transition hover:bg-indigo-50 focus:outline-none focus:ring-2 focus:ring-indigo-300 disabled:opacity-60 dark:border-gray-500 dark:text-indigo-400 dark:hover:bg-indigo-900/30">{{ __('Resend') }}</button>
                                                    <button type="button" data-pending-action="cancel" data-confirm-label="{{ __('Confirm cancel') }}" class="rounded-full border border-red-200 px-3 py-1.5 text-xs font-medium text-red-600 transition hover:bg-red-50 focus:outline-none focus:ring-2 focus:ring-red-300 disabled:opacity-60 dark:border-red-900 dark:text-red-400 dark:hover:bg-red-900/30">{{ __('Cancel invite') }}</button>
                                                </div>
                                            </li>
                                        </template>

                                        <a data-invite-accounts href="#" class="mt-2 inline-block text-xs font-medium text-indigo-700 underline underline-offset-4 dark:text-indigo-300">{{ __('Manage accounts') }}</a>
                                        </div>
                                    </section>
                                @endif
                            </div>
                        @endforeach

                        @if (isset($definition['pin']) && $maps['enabled'])
                            @include('masterlists.partials.pin-picker', ['mode' => $mode, 'pin' => $definition['pin']])
                        @endif

                        <div class="flex justify-end gap-3 pt-2">
                            <button type="button" class="{{ $cancelButton }}" x-on:click="show = false">{{ __('Cancel') }}</button>
                            <x-work.button>{{ $mode === 'create' ? __('Add') : __('Save') }}</x-work.button>
                        </div>
                    </form>
                </div>
            </x-ui.drawer>
        @endforeach

        @if ($type === 'stores')
            <x-ui.modal name="sync-stores-modal" size="2xl">
                {{-- Header and buttons stay in view; only the middle scrolls. --}}
                <form id="sync-stores-form" method="POST" action="{{ route('stores.sync') }}" class="flex max-h-[calc(100dvh-2rem)] flex-col"
                      data-checking="{{ __('Checking the customer list. This can take a minute.') }}"
                      data-syncing="{{ __('Syncing. Keep this page open.') }}"
                      data-failed="{{ __('The sync did not run. Try again.') }}"
                      data-stale="{{ __('You changed what to sync. Press Check to see what will change.') }}"
                      data-hint="{{ __('Press Check to see what will change.') }}"
                      data-unsaved="off">
                    @csrf
                    <input type="hidden" name="chosen" value="1">
                    <div class="shrink-0 border-b border-gray-100 px-6 pb-4 pt-6 dark:border-gray-700">
                        <h3 class="text-lg font-semibold text-gray-900 dark:text-white">{{ __('Sync stores') }}</h3>
                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ __('Bring store details in from the customer list, your way. Nothing changes until you press Check, read what will change, and then Confirm sync.') }}</p>
                    </div>
                    <div id="sync-stores-body" class="min-h-0 flex-1 overflow-y-auto px-6 pb-6">
                        @include('masterlists.partials.sync-options')
                        <div id="sync-stores-errors" class="mt-4 hidden rounded-lg bg-red-50 p-3 text-sm text-red-700 dark:bg-red-900/30 dark:text-red-300"></div>
                        <div id="sync-stores-result" class="mt-5 rounded-xl border border-gray-200 p-4 dark:border-gray-700">
                            <h4 class="text-sm font-semibold text-gray-900 dark:text-white">{{ __('4. What will change') }}</h4>
                            <p id="sync-stores-summary" aria-live="polite" class="mt-1 text-sm leading-6 text-gray-500 dark:text-gray-400">{{ __('Press Check to see what will change.') }}</p>
                            {{-- Filled by masterlists.js after Check (textContent only). No display class on the wrapper: `hidden` must win. --}}
                            <div id="sync-stores-details" hidden class="mt-3"
                                  data-label-fields="{{ __('Stores changed, by field') }}"
                                  data-label-changed="{{ __('Stores to update') }}"
                                  data-label-new="{{ __('Stores to add') }}"
                                  data-label-more="{{ __('and :count more, not listed here.') }}"
                                  data-label-empty="{{ __('(empty)') }}"
                                  data-label-code="{{ __('Store code') }}"
                                  data-label-name="{{ __('Name') }}"
                                  data-label-change="{{ __('What changes') }}">
                                <ul id="sync-stores-fields" class="flex flex-wrap gap-2"></ul>
                                <div id="sync-stores-lists" class="mt-3 space-y-2"></div>
                            </div>
                        </div>
                    </div>
                    <div class="flex shrink-0 justify-end gap-3 border-t border-gray-100 px-6 py-4 dark:border-gray-700">
                        <button type="button" class="{{ $cancelButton }}" x-on:click="show = false">{{ __('Cancel') }}</button>
                        <x-work.button type="button" variant="secondary" id="sync-stores-check">{{ __('Check') }}</x-work.button>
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
