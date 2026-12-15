{{--
    A small card floating at the bottom of the page that asks the person to install the app (the landing page and the
    sign in pages). It is hidden until the browser says the app can be installed (resources/js/ui/pwa.js removes
    `hidden`; on an iPhone it explains the Share menu instead), never shows inside the installed app, and "Not now"
    keeps it away for a week in this browser. The Install button is `[data-pwa-install]`, the same one the signed-in
    account menu has, so pwa.js runs the install for both.

    `safe-area-inset-bottom` keeps it above the home bar of a phone.
--}}
<div data-pwa-banner role="region" aria-label="{{ __('Install app') }}"
     class="animate-fade-up fixed inset-x-4 bottom-4 z-40 mx-auto hidden max-w-md pb-[env(safe-area-inset-bottom)]">
    <div class="flex items-center gap-3 rounded-2xl border border-gray-200 bg-white p-3 pr-2 shadow-card-lift dark:border-gray-700 dark:bg-gray-800">
        <x-application-logo class="h-11 w-11 flex-shrink-0" />

        <div class="min-w-0 flex-1">
            <p class="truncate text-sm font-semibold text-gray-900 dark:text-white">{{ __('Install :app', ['app' => \App\Models\Setting::appName()]) }}</p>
            <p class="text-xs leading-snug text-gray-500 dark:text-gray-400">{{ __('Open it from your home screen, like any other app.') }}</p>
        </div>

        <button type="button" data-pwa-install
                class="hidden flex-shrink-0 rounded-full bg-indigo-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-indigo-700 focus:outline-none focus:ring-4 focus:ring-indigo-300 dark:focus:ring-indigo-800">
            {{ __('Install') }}
        </button>

        <button type="button" data-pwa-dismiss title="{{ __('Not now') }}" aria-label="{{ __('Not now') }}"
                class="inline-flex h-9 w-9 flex-shrink-0 items-center justify-center rounded-full text-gray-400 transition hover:bg-gray-100 hover:text-gray-700 focus:outline-none focus:ring-4 focus:ring-gray-200 dark:hover:bg-gray-700 dark:hover:text-white dark:focus:ring-gray-700">
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18" /></svg>
        </button>
    </div>
</div>
