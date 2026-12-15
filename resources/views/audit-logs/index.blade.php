<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-3">
            <div class="min-w-0">
                <div class="flex min-h-11 items-center gap-2">
                    <h2 class="text-2xl font-bold tracking-tight text-gray-900 dark:text-white">{{ __('Audit Trail') }}</h2>
                    <x-module-guide />
                </div>
                <p class="-mt-1 text-sm text-gray-500 dark:text-gray-400">
                    {{ __('Who did what, and when. Entries cannot be edited or deleted.') }}
                </p>
            </div>

            <a id="audit-export" href="{{ $exportUrl }}" data-soft-nav="off"
               class="header-pill border-transparent bg-indigo-600 text-white"
               title="{{ __('The filtered list, newest first, up to :count rows.', ['count' => number_format($exportLimit)]) }}">
                {{ __('Export CSV') }}
            </a>
        </div>
    </x-slot>

    @php
        $field = 'mt-1 block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-base text-gray-900 transition focus:border-indigo-500 focus:outline-none focus:ring-4 focus:ring-indigo-100 sm:text-sm dark:border-gray-600 dark:bg-gray-700 dark:text-white dark:focus:border-indigo-400 dark:focus:ring-indigo-400/30';
        $label = 'block text-xs font-medium text-gray-600 dark:text-gray-300';
    @endphp

    <div id="audit-root" class="container mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8"
         data-failed="{{ __('The list could not be loaded. Please try again.') }}">
        {{-- The same collapsible bar as My Orders (<x-ui.filter-bar>). The list below reloads with AJAX as
             the search / filters change (audit-logs.js); without the script it is a plain GET form. --}}
        <x-ui.filter-bar prefix="audit" :action="route('audit-logs.index')" :label="__('Search and filter the audit trail')"
                         :placeholder="__('Person, action, record, IP…')" :q="$filters['q'] ?? ''"
                         :filters="collect(['event', 'outcome', 'from', 'to'])->filter(fn ($key) => ! empty($filters[$key]))->count()"
                         :hidden="['user' => $filters['user'] ?? null]">
            <div>
                <label for="audit-event" class="{{ $label }}">{{ __('Type') }}</label>
                <select id="audit-event" name="event" class="{{ $field }}">
                    <option value="">{{ __('All') }}</option>
                    @foreach ($events as $event)
                        <option value="{{ $event }}" @selected(($filters['event'] ?? '') === $event)>{{ ucfirst($event) }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label for="audit-outcome" class="{{ $label }}">{{ __('Result') }}</label>
                <select id="audit-outcome" name="outcome" class="{{ $field }}">
                    <option value="">{{ __('All') }}</option>
                    @foreach ($outcomes as $outcome)
                        <option value="{{ $outcome }}" @selected(($filters['outcome'] ?? '') === $outcome)>{{ ucfirst($outcome) }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label for="audit-from" class="{{ $label }}">{{ __('From') }}</label>
                <input type="date" id="audit-from" name="from" value="{{ $filters['from'] ?? '' }}" class="{{ $field }}">
            </div>

            <div>
                <label for="audit-to" class="{{ $label }}">{{ __('To') }}</label>
                <input type="date" id="audit-to" name="to" value="{{ $filters['to'] ?? '' }}" class="{{ $field }}">
            </div>
        </x-ui.filter-bar>

        <div id="audit-results" aria-live="polite" class="transition-opacity duration-200">
            @include('audit-logs.results')
        </div>
    </div>

    @push('scripts')
        <x-page-module name="audit-logs" />
    @endpush
</x-app-layout>
