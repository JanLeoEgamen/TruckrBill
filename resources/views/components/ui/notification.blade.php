@props([
    'timeout' => null,
])

@php
    $success = session('success');
    $error   = session('error');
    $warning = session('warning');
    $info    = session('info');
    // {label, url}: a button that leads on from the message (Controller::toastLink).
    $link    = session('toast_link');

    // A milestone (ui/celebrate.js): what the person can do next of the same kind, from their own work queue. Only read when
    // a controller asked for the effect, so an ordinary page costs nothing.
    $celebrate = session('success') ? session('celebrate') : null;
    $next      = $celebrate && auth()->check() ? \App\Support\CelebrateNext::for(auth()->user(), $celebrate, session('celebrate_from')) : null;

    $show    = $success || $error || $warning || $info;
    $message = $success ?? $error ?? $warning ?? $info;
    $type    = $success ? 'success' : ($error ? 'error' : ($warning ? 'warning' : 'info'));

    // Same reading time as the AJAX toasts (resources/js/ui/toast.js): errors and warnings stay longer.
    $timeout ??= in_array($type, ['error', 'warning'], true) ? 9000 : 7000;

    $title = match ($type) {
        'success' => __('Success'),
        'error'   => __('Error'),
        'warning' => __('Warning'),
        default   => __('Information'),
    };

    $color = match ($type) {
        'success' => 'border-green-500 bg-green-50 dark:bg-green-900/20',
        'error'   => 'border-red-500 bg-red-50 dark:bg-red-900/20',
        'warning' => 'border-amber-500 bg-amber-50 dark:bg-amber-900/20',
        default   => 'border-blue-500 bg-blue-50 dark:bg-blue-900/20',
    };

    $icon = match ($type) {
        'success' => '<svg class="h-5 w-5 text-green-600" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd" /></svg>',
        'error'   => '<svg class="h-5 w-5 text-red-600" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a1 1 0 000 2v3a1 1 0 001 1h1a1 1 0 100-2v-3a1 1 0 00-1-1H9z" clip-rule="evenodd" /></svg>',
        'warning' => '<svg class="h-5 w-5 text-amber-600" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M8.257 3.099c.765-1.36 2.722-1.36 3.486 0l5.58 9.92c.75 1.334-.213 2.98-1.742 2.98H4.42c-1.53 0-2.493-1.646-1.743-2.98l5.58-9.92zM11 13a1 1 0 11-2 0 1 1 0 012 0zm-1-8a1 1 0 100 2h2a1 1 0 100-2H9z" clip-rule="evenodd" /></svg>',
        default   => '<svg class="h-5 w-5 text-blue-600" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a1 1 0 000 2v3a1 1 0 001 1h1a1 1 0 100-2v-3a1 1 0 00-1-1H9z" clip-rule="evenodd" /></svg>',
    };
@endphp

{{--
    Non-blocking toast. It used to render as a full-screen modal with a
    backdrop, which locked the whole UI for {{ $timeout }}ms after every save.
--}}
@if ($show)
    <div x-data="{ show: true, t: null, run() { this.t = setTimeout(() => this.show = false, {{ $timeout }}) }, hold() { clearTimeout(this.t) } }"
         x-init="run()"
         @mouseenter="hold()"
         @mouseleave="run()"
         x-show="show"
         x-cloak
         role="status"
         aria-live="polite"
         data-flash="{{ $type }}"
         data-message="{{ $message }}"
         {{-- A milestone (ui/celebrate.js) plays its effect over the toast; only a success can carry one. --}}
         @if ($type === 'success' && $celebrate) data-celebrate="{{ $celebrate }}" @endif
         @if ($next) data-next-label="{{ $next['label'] }}" data-next-url="{{ $next['url'] }}" @if ($next['count']) data-next-count="{{ $next['count'] }}" @endif @endif
         @if ($link) data-link-label="{{ $link['label'] }}" data-link-url="{{ $link['url'] }}" @endif
         x-transition:enter="transition ease-out duration-300"
         x-transition:enter-start="opacity-0 translate-x-6"
         x-transition:enter-end="opacity-100 translate-x-0"
         x-transition:leave="transition ease-in duration-300"
         x-transition:leave-start="opacity-100 translate-x-0"
         x-transition:leave-end="opacity-0 translate-x-6"
         class="app-toast fixed bottom-4 right-4 z-[100] w-[calc(100%-2rem)] max-w-sm">

        <div class="{{ $color }} flex items-start gap-3 rounded-lg border-l-4 p-4 shadow-lg">
            <div class="flex-shrink-0">{!! $icon !!}</div>

            <div class="min-w-0 flex-1">
                <h3 class="text-sm font-semibold text-gray-900 dark:text-white">{{ $title }}</h3>
                <div class="mt-1 text-sm text-gray-700 dark:text-gray-200">{{ $message }}</div>
                @if ($link)
                    <a href="{{ $link['url'] }}" data-soft-nav @click="show = false"
                       class="mt-2 inline-flex rounded-lg bg-indigo-600 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-gray-400">{{ $link['label'] }}</a>
                @endif
            </div>

            <button type="button"
                    @click="show = false"
                    class="-m-1 flex-shrink-0 rounded-lg p-1 text-gray-500 transition hover:bg-black/5 hover:text-gray-900 focus:outline-none focus:ring-2 focus:ring-gray-400 dark:text-gray-300 dark:hover:bg-white/10 dark:hover:text-white">
                <span class="sr-only">{{ __('Dismiss') }}</span>
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                </svg>
            </button>
        </div>
    </div>
@endif
