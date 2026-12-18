{{-- A company's driver link (DriverPassController::show): public. Two steps on one form: 1) tap your name, 2) type
     your PIN. It lists the drivers that have a PIN by short name ("Juan C."); it prints only what the controller
     hands it. Alpine (inline, no page module: this page is outside the signed-in shell) moves between the steps.
     A refused sign in comes back on step 2 with the same name, or on step 1 when no name was sent. --}}
@php
    $picked = $drivers->firstWhere('id', (int) old('driver'));
@endphp
<x-public-page :title="__('Driver sign in')" :account="false" :card="false">
    <x-slot name="head">
        <meta name="robots" content="noindex, nofollow">
        <meta name="referrer" content="no-referrer">
    </x-slot>

    <section class="animate-fade-up relative overflow-hidden rounded-3xl bg-hero p-6 text-white shadow-card-lift sm:p-8">
        <span class="pointer-events-none absolute -right-16 -top-20 h-56 w-56 rounded-full bg-white/10" aria-hidden="true"></span>
        <p class="relative text-sm font-medium text-white/75">{{ __('Driver sign in') }}</p>
        <h1 class="relative mt-1 text-3xl font-bold tracking-tight">{{ $company }}</h1>
    </section>

    @if ($drivers->isEmpty())
        <x-work.empty class="mt-4" icon="drivers" :message="__('No driver can sign in yet. Ask your trucker to give you a PIN.')" />
    @else
        <form method="POST" action="{{ route('driver.sign-in', $token) }}" class="mt-4 space-y-4"
              x-data="{ driver: {{ $picked ? (int) $picked->id : 'null' }}, name: @js($picked?->label ?? ''), step: {{ $picked ? 2 : 1 }} }">
            @csrf
            <input type="hidden" name="driver" x-model="driver">

            <x-work.errors />

            {{-- Step 1: who are you. A tap on a name goes straight on. --}}
            <section x-show="step === 1" @if ($picked) x-cloak @endif class="animate-fade-up rounded-3xl bg-white p-5 shadow-card dark:bg-gray-800">
                <p class="text-xs font-semibold uppercase tracking-wide text-indigo-700 dark:text-indigo-300">{{ __('Step 1 of 2') }}</p>
                <h2 class="mb-3 mt-1 text-lg font-bold text-gray-900 dark:text-white">{{ __('Tap your name') }}</h2>

                <div class="grid gap-2">
                    @foreach ($drivers as $driver)
                        <button type="button" data-driver-name
                                x-on:click="driver = {{ (int) $driver->id }}; name = @js($driver->label); step = 2"
                                class="flex min-h-14 w-full items-center justify-between gap-3 rounded-2xl border-2 border-gray-200 px-4 text-left text-lg font-semibold text-gray-800 transition hover:border-indigo-400 hover:bg-indigo-50 focus:outline-none focus-visible:ring-4 focus-visible:ring-indigo-200 dark:border-gray-600 dark:text-gray-100 dark:hover:border-indigo-400 dark:hover:bg-indigo-400/10 dark:focus-visible:ring-gray-600">
                            <span>{{ $driver->label }}</span>
                            <svg class="h-5 w-5 shrink-0 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 6l6 6-6 6" /></svg>
                        </button>
                    @endforeach
                </div>
            </section>

            {{-- Step 2: the PIN. The field is only on the page here, so step 1 never trips over a required field. --}}
            <template x-if="step === 2">
                <section class="animate-fade-up rounded-3xl bg-white p-5 shadow-card dark:bg-gray-800">
                    <p class="text-xs font-semibold uppercase tracking-wide text-indigo-700 dark:text-indigo-300">{{ __('Step 2 of 2') }}</p>

                    <div class="mt-2 flex items-center justify-between gap-3 rounded-2xl border border-indigo-300 bg-indigo-50 px-4 py-3 dark:border-indigo-400/40 dark:bg-indigo-400/10">
                        <span class="min-w-0 truncate text-lg font-semibold text-indigo-900 dark:text-indigo-100" x-text="name"></span>
                        <button type="button" x-on:click="step = 1; driver = null"
                                class="shrink-0 text-sm font-semibold text-indigo-700 underline-offset-4 hover:underline focus:outline-none focus-visible:ring-4 focus-visible:ring-indigo-200 dark:text-indigo-300">{{ __('Not you?') }}</button>
                    </div>

                    <label for="pin" class="mb-2 mt-4 block text-lg font-bold text-gray-900 dark:text-white">{{ __('Type your PIN') }}</label>
                    <input id="pin" x-ref="pin" x-init="$el.focus()" type="password" name="pin" inputmode="numeric" pattern="[0-9]*" minlength="4" maxlength="6" required
                           autocomplete="off" class="work-input text-center text-3xl tracking-[0.4em]" aria-describedby="pin-help">
                    <p id="pin-help" class="mt-2 text-xs text-gray-500 dark:text-gray-400">{{ __('4 to 6 numbers. Your trucker gave it to you.') }}</p>

                    <x-work.button class="mt-4 w-full text-base">{{ __('Sign in') }}</x-work.button>
                </section>
            </template>
        </form>

        <p class="mt-4 text-center text-xs text-gray-400 dark:text-gray-500">{{ __('Your name is not here? Ask your trucker to turn on your sign in.') }}</p>
    @endif
</x-public-page>
