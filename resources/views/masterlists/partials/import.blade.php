{{-- Import a list from an Excel file, a modal in three steps: get the template, upload and check the file,
     review and confirm. All or nothing ($import is its App\Support\ExcelImport), driven by
     resources/js/ui/import-wizard.js. --}}
@php
    $records = $import::NOUN[1];
    $close = 'rounded-full border border-gray-200 p-2 text-gray-500 transition hover:bg-gray-100 hover:text-gray-900 focus:outline-none focus:ring-4 focus:ring-gray-200 dark:border-gray-600 dark:text-gray-400 dark:hover:bg-gray-700 dark:hover:text-white';
@endphp

<x-ui.modal name="import-records-modal" size="2xl">
    <div class="border-b border-gray-100 px-6 pb-4 pt-5 dark:border-gray-700">
        <div class="flex items-center justify-between">
            <h3 class="text-lg font-semibold text-gray-900 dark:text-white">{{ __('Import :records', ['records' => $records]) }}</h3>
            <button type="button" class="{{ $close }}" x-on:click="show = false">
                <span class="sr-only">{{ __('Close') }}</span>
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 6L6 18M6 6l12 12" /></svg>
            </button>
        </div>

        {{-- Where the person is: the number of the step, its name, a line between them. --}}
        <ol class="mt-4 flex items-center gap-2 text-xs" aria-label="{{ __('Steps') }}">
            @foreach ([1 => __('Template'), 2 => __('Upload'), 3 => __('Review')] as $number => $name)
                <li data-import-stepper="{{ $number }}" class="flex items-center gap-2 {{ $number < 3 ? 'flex-1' : '' }}">
                    <span data-import-dot class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-gray-200 text-[11px] font-semibold text-gray-600 dark:bg-gray-700 dark:text-gray-300">{{ $number }}</span>
                    <span data-import-name class="hidden font-medium text-gray-500 sm:inline dark:text-gray-400">{{ $name }}</span>
                    @if ($number < 3)
                        <span class="h-px flex-1 bg-gray-200 dark:bg-gray-700" aria-hidden="true"></span>
                    @endif
                </li>
            @endforeach
        </ol>
    </div>

    <form id="import-records-form" method="POST" action="{{ route($type . '.import') }}" enctype="multipart/form-data"
          data-modal="import-records-modal"
          data-choose-file="{{ __('Choose the Excel file to import.') }}"
          data-failed="{{ __('The file could not be imported. Try again.') }}">
        @csrf
        {{-- 1 while checking the file (nothing is saved), 0 on the final confirm. --}}
        <input type="hidden" name="preview" value="1">

        <div class="px-6 py-5">
            <section data-import-step="1">
                <p class="text-sm font-semibold text-gray-900 dark:text-white">{{ __('Get your file') }}</p>
                <p class="mt-3 text-sm text-gray-600 dark:text-gray-300">{{ __('Change the current :records, or start from a blank template to add new ones.', ['records' => $records]) }}</p>
                <div class="mt-4 flex flex-wrap gap-2">
                    <x-work.button :href="route($type . '.import.template', ['current' => 1])" download data-soft-nav="off">{{ __('Download current :records', ['records' => $records]) }}</x-work.button>
                    <x-work.button variant="secondary" :href="route($type . '.import.template')" download data-soft-nav="off">{{ __('Blank template') }}</x-work.button>
                </div>
                <ol class="mt-4 list-decimal space-y-1 pl-5 text-xs text-gray-600 dark:text-gray-400">
                    @foreach ($import::tips() as $tip)
                        <li>{{ __($tip) }}</li>
                    @endforeach
                    <li>{{ __('Save it as .xlsx, then continue.') }}</li>
                </ol>
                <p class="mt-4 text-xs text-gray-500 dark:text-gray-400">{{ __('Already have your file? Just press Next.') }}</p>
            </section>

            <section data-import-step="2" class="hidden">
                <p class="text-sm font-semibold text-gray-900 dark:text-white">{{ __('Upload your file') }}</p>

                <div id="import-records-errors" role="alert" class="mt-3 hidden max-h-56 space-y-1 overflow-y-auto rounded-lg bg-red-50 p-3 text-sm text-red-700 dark:bg-red-900/30 dark:text-red-300"></div>

                <div class="mt-4">
                    <label for="import-records-file" class="sr-only">{{ __('Excel file') }}</label>
                    <input type="file" name="file" id="import-records-file"
                           accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
                           class="block w-full cursor-pointer rounded-xl border border-gray-200 bg-gray-50 text-sm text-gray-700 file:mr-4 file:cursor-pointer file:border-0 file:bg-gray-200 file:px-4 file:py-2.5 file:text-sm file:font-medium file:text-gray-700 hover:file:bg-gray-300 focus:outline-none focus:ring-4 focus:ring-gray-200 dark:border-gray-600 dark:bg-gray-700/60 dark:text-gray-200 dark:file:bg-gray-600 dark:file:text-gray-100 dark:hover:file:bg-gray-500 dark:focus:ring-gray-600">
                </div>
                <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">{{ __('Excel (.xlsx), up to 2 MB and 5,000 rows. Check file saves nothing.') }}</p>
            </section>

            <section data-import-step="3" class="hidden">
                <p class="text-sm font-semibold text-gray-900 dark:text-white">{{ __('Review before saving') }}</p>
                <div id="import-records-summary" class="mt-3 rounded-lg bg-emerald-50 p-4 text-sm leading-6 text-emerald-800 dark:bg-emerald-900/30 dark:text-emerald-200"></div>
                <ul id="import-records-details" tabindex="0" aria-label="{{ __('Changes in the file') }}" class="mt-3 max-h-[40vh] divide-y divide-gray-100 overflow-y-auto text-sm dark:divide-gray-700"></ul>
                <p class="mt-3 text-xs text-gray-500 dark:text-gray-400">{{ __($import::NOTE) }}</p>
            </section>
        </div>

        <div class="flex items-center justify-end gap-3 border-t border-gray-100 px-6 py-4 dark:border-gray-700">
            <x-work.button type="button" variant="secondary" x-on:click="show = false">{{ __('Cancel') }}</x-work.button>
            <x-work.button type="button" variant="secondary" id="import-records-back" class="hidden">{{ __('Back') }}</x-work.button>
            <x-work.button type="button" id="import-records-next">{{ __('Next') }}</x-work.button>
            <x-work.button id="import-records-submit" class="hidden"
                           data-check-label="{{ __('Check file') }}" data-checking-label="{{ __('Checking...') }}"
                           data-confirm-label="{{ __('Confirm import') }}" data-saving-label="{{ __('Importing...') }}">{{ __('Check file') }}</x-work.button>
        </div>
    </form>
</x-ui.modal>
