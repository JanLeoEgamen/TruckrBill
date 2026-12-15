{{-- "Continue with Google" + an "or" divider. Renders nothing until GOOGLE_CLIENT_ID / GOOGLE_CLIENT_SECRET
     are set, so a fresh install shows no dead button. It is a plain link (a GET to Google's consent screen).
     The four logo colours are Google's brand rules, the one place hard-coded hex is allowed. --}}
@props(['invite' => null])

@if (\App\Http\Controllers\Auth\GoogleAuthController::enabled())
    <div class="mt-6">
        <div class="relative flex items-center" aria-hidden="true">
            <div class="flex-grow border-t border-gray-200 dark:border-gray-700"></div>
            <span class="mx-3 text-xs uppercase tracking-wider text-gray-400 dark:text-gray-500">{{ __('or') }}</span>
            <div class="flex-grow border-t border-gray-200 dark:border-gray-700"></div>
        </div>

        <a href="{{ route('google.redirect', array_filter(['invite' => $invite])) }}" data-neutral
           class="mt-6 flex w-full items-center justify-center gap-3 rounded-full border border-gray-200 bg-white px-5 py-3 text-sm font-semibold text-gray-700 transition hover:bg-gray-50 focus:outline-none focus:ring-4 focus:ring-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-100 dark:hover:bg-gray-600 dark:focus:ring-gray-600">
            <svg class="h-5 w-5" viewBox="0 0 48 48" aria-hidden="true">
                <path fill="#EA4335" d="M24 9.5c3.54 0 6.71 1.22 9.21 3.6l6.85-6.85C35.9 2.38 30.47 0 24 0 14.62 0 6.51 5.38 2.56 13.22l7.98 6.19C12.43 13.72 17.74 9.5 24 9.5z"/>
                <path fill="#4285F4" d="M46.98 24.55c0-1.57-.15-3.09-.38-4.55H24v9.02h12.94c-.58 2.96-2.26 5.48-4.78 7.18l7.73 6c4.51-4.18 7.09-10.36 7.09-17.65z"/>
                <path fill="#FBBC05" d="M10.53 28.59A14.5 14.5 0 0 1 9.5 24c0-1.59.28-3.14.76-4.59l-7.98-6.19A23.99 23.99 0 0 0 0 24c0 3.77.9 7.35 2.56 10.78l7.97-6.19z"/>
                <path fill="#34A853" d="M24 48c6.48 0 11.93-2.13 15.89-5.81l-7.73-6c-2.15 1.45-4.92 2.3-8.16 2.3-6.26 0-11.57-4.22-13.47-9.91l-7.98 6.19C6.51 42.62 14.62 48 24 48z"/>
            </svg>
            {{ __('Continue with Google') }}
        </a>
    </div>
@endif
