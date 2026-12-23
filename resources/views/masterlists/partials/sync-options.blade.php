{{-- The recipe of the Sync stores window: which stores, what to do with each field, optionally only some codes. Needs $definition (the stores list). A partial of its own because a php block cannot share a view with the inline php call of index. Segmented pills, not dropdowns: every choice is visible and nothing is cut off. --}}
@php
    $syncModes = [
        'update' => [__('Update'), __('Replace the value when the customer list differs')],
        'fill' => [__('Fill empty'), __('Only where the store has nothing yet')],
        'skip' => [__('Skip'), __('Do not touch this field')],
    ];
    $syncModeLook = [
        'update' => 'peer-checked:bg-accent peer-checked:text-accent-on',
        'fill' => 'peer-checked:bg-accent peer-checked:text-accent-on',
        'skip' => 'peer-checked:bg-gray-300 peer-checked:text-gray-800 dark:peer-checked:bg-gray-500 dark:peer-checked:text-white',
    ];
    $syncScopes = [
        'all' => [__('Update and add'), __('The whole customer list: update the stores I have and add the new ones.')],
        'existing' => [__('Update only'), __('Keep my list of stores as it is: nothing is added.')],
        'new' => [__('Add only'), __('Add the new stores and leave the ones I already have.')],
    ];
@endphp
<section class="mt-5">
    <h4 class="text-sm font-semibold text-gray-900 dark:text-white">{{ __('1. Which stores') }}</h4>
    <div class="mt-2 grid gap-2 sm:grid-cols-3">
        @foreach ($syncScopes as $value => [$title, $hint])
            <label class="cursor-pointer">
                <input type="radio" name="scope" value="{{ $value }}" @checked($value === 'all') data-sync-option class="peer sr-only">
                <span class="flex h-full flex-col rounded-xl border border-gray-200 p-3 transition peer-checked:border-indigo-600 peer-checked:bg-indigo-50 peer-focus-visible:ring-2 peer-focus-visible:ring-indigo-500 peer-focus-visible:ring-offset-1 hover:border-gray-300 dark:border-gray-600 dark:peer-checked:bg-gray-700">
                    <span class="text-sm font-medium text-gray-900 dark:text-white">{{ $title }}</span>
                    <span class="mt-0.5 text-xs leading-5 text-gray-500 dark:text-gray-400">{{ $hint }}</span>
                </span>
            </label>
        @endforeach
    </div>
</section>

<section class="mt-5">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h4 class="text-sm font-semibold text-gray-900 dark:text-white">{{ __('2. What to do with each field') }}</h4>
        <div class="flex items-center gap-1.5 text-xs text-gray-500 dark:text-gray-400">
            <span>{{ __('Set all:') }}</span>
            @foreach ($syncModes as $value => [$label, $hint])
                <button type="button" data-sync-all="{{ $value }}" title="{{ $hint }}"
                        class="rounded-full border border-gray-200 px-2.5 py-1 font-medium text-gray-700 transition hover:bg-gray-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-700">{{ $label }}</button>
            @endforeach
        </div>
    </div>
    <p class="mt-1 text-xs leading-5 text-gray-500 dark:text-gray-400">{{ __('A blank in the customer list never erases a value. A new store gets every field you do not skip.') }}</p>
    <div class="mt-2 divide-y divide-gray-100 overflow-hidden rounded-xl border border-gray-200 dark:divide-gray-700 dark:border-gray-700">
        @foreach (\App\Support\StoreSync::fields() as $syncField)
            <div data-sync-row data-mode="update" class="flex items-center justify-between gap-3 px-3 py-2 text-sm text-gray-900 transition data-[mode=skip]:bg-gray-50 data-[mode=skip]:text-gray-400 dark:text-gray-100 dark:data-[mode=skip]:bg-gray-900/40 dark:data-[mode=skip]:text-gray-500">
                <span class="min-w-0 truncate">{{ __($definition['fields'][$syncField]['label']) }}</span>
                <div role="radiogroup" aria-label="{{ __($definition['fields'][$syncField]['label']) }}" class="inline-flex shrink-0 rounded-full bg-gray-100 p-0.5 dark:bg-gray-700">
                    @foreach ($syncModes as $value => [$label, $hint])
                        <label class="cursor-pointer" title="{{ $hint }}">
                            <input type="radio" name="modes[{{ $syncField }}]" value="{{ $value }}" @checked($value === 'update') data-sync-option data-sync-mode class="peer sr-only">
                            <span class="block rounded-full px-3 py-1 text-xs font-medium text-gray-600 transition peer-focus-visible:ring-2 peer-focus-visible:ring-indigo-500 dark:text-gray-300 {{ $syncModeLook[$value] }}">{{ $label }}</span>
                        </label>
                    @endforeach
                </div>
            </div>
        @endforeach
    </div>
</section>

<details class="mt-5 rounded-xl border border-gray-200 dark:border-gray-700">
    <summary class="cursor-pointer select-none px-3 py-2.5 text-sm font-semibold text-gray-900 dark:text-white">{{ __('3. Only some stores (optional)') }}</summary>
    <div class="border-t border-gray-100 p-3 dark:border-gray-700">
        <textarea name="codes" rows="3" data-sync-option placeholder="{{ __('One store code per line, or separated by commas') }}" class="work-input"></textarea>
        <p class="mt-1 text-xs leading-5 text-gray-500 dark:text-gray-400">{{ __('Leave empty to sync every store. With codes, only those stores are looked at: a good way to try a sync on a few stores first.') }}</p>
    </div>
</details>
