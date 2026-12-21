{{-- A company's driver link (DriverPassController::show): public. Two steps on one form: 1) tap your name, 2) type
     your PIN. It lists the drivers that have a PIN by short name ("Juan C."); it prints only what the controller
     hands it. Alpine (inline, no page module: this page is outside the signed-in shell) moves between the steps.
     A refused sign in comes back on step 2 with the same name, or on step 1 when no name was sent. --}}
@php
    $picked = $drivers->firstWhere('id', (int) old('driver'));
@endphp
<x-driver-page :title="__('Driver sign in')">
    <x-slot name="head">
        <meta name="robots" content="noindex, nofollow">
        <meta name="referrer" content="no-referrer">
    </x-slot>

    @if ($drivers->isEmpty())
        <section class="animate-fade-up relative overflow-hidden rounded-3xl bg-hero p-6 text-white shadow-card-lift sm:p-8">
            <span class="pointer-events-none absolute -right-16 -top-20 h-56 w-56 rounded-full bg-white/10" aria-hidden="true"></span>
            <p class="relative text-sm font-medium text-white/75">{{ __('Driver sign in') }}</p>
            <h1 class="relative mt-1 text-3xl font-bold tracking-tight">{{ $company }}</h1>
        </section>

        <x-work.empty class="mt-4" icon="drivers" :message="__('No driver can sign in yet. Ask your trucker to give you a PIN.')" />
    @else
        {{-- data-unsaved="off": nothing here is worth saving, and the sixth number submits by itself, which the
             unsaved-changes guard (ui/unsaved-guard.js) would answer with the browser's "Reload site?" box. --}}
        <form method="POST" action="{{ route('driver.sign-in', $token) }}" class="space-y-4" data-unsaved="off"
              x-data="{ driver: {{ $picked ? (int) $picked->id : 'null' }}, name: @js($picked?->label ?? ''), step: {{ $picked ? 2 : 1 }} }">
            @csrf
            <input type="hidden" name="driver" x-model="driver">

            {{-- The company's card is the page's heading on step 1 only. On the PIN step it is gone, so the keypad
                 sits higher on a phone, and the company is the small line in the driver's chip instead. --}}
            <section x-show="step === 1" @if ($picked) x-cloak @endif class="animate-fade-up relative overflow-hidden rounded-3xl bg-hero p-6 text-white shadow-card-lift sm:p-8">
                <span class="pointer-events-none absolute -right-16 -top-20 h-56 w-56 rounded-full bg-white/10" aria-hidden="true"></span>
                <p class="relative text-sm font-medium text-white/75">{{ __('Driver sign in') }}</p>
                <h1 class="relative mt-1 text-3xl font-bold tracking-tight">{{ $company }}</h1>
            </section>

            {{-- A refused PIN: the message pops in with a red ring (see .pin-error-pop). --}}
            @if ($errors->has('pin'))
                <div class="pin-error-pop"><x-work.errors /></div>
            @else
                <x-work.errors />
            @endif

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

            {{-- Step 2: the PIN, on a keypad (a phone's own keyboard hides half the screen). Six dots fill as the
                 driver types and the form goes by itself on the sixth number. The hidden `pin` field is only on the
                 page here, so step 1 never posts one. A desktop keyboard works too (digits and Backspace). --}}
            <template x-if="step === 2">
                <section class="animate-fade-up rounded-3xl bg-white p-5 shadow-card dark:bg-gray-800"
                         x-data="{
                             pin: '',
                             busy: false,
                             press(digit) {
                                 if (this.busy || this.pin.length >= 6) return;
                                 this.pin += digit;
                                 if (this.pin.length === 6) {
                                     this.busy = true;
                                     this.$nextTick(() => this.$root.closest('form').submit());
                                 }
                             },
                             back() { if (!this.busy) this.pin = this.pin.slice(0, -1); },
                             key(event) {
                                 if (event.ctrlKey || event.metaKey || event.altKey) return;
                                 if (/^[0-9]$/.test(event.key)) { event.preventDefault(); this.press(event.key); }
                                 else if (event.key === 'Backspace') { event.preventDefault(); this.back(); }
                             },
                         }"
                         x-on:keydown.window="key($event)"
                         x-on:pageshow.window="pin = ''; busy = false">
                    <p class="text-xs font-semibold uppercase tracking-wide text-indigo-700 dark:text-indigo-300">{{ __('Step 2 of 2') }}</p>

                    <div class="mt-2 flex items-center justify-between gap-3 rounded-2xl border border-indigo-300 bg-indigo-50 px-4 py-3 dark:border-indigo-400/40 dark:bg-indigo-400/10">
                        {{-- The driver's name and, small under it, the company: on the PIN step the big card above has
                             scrolled away behind the keys, so the chip says whose link this is. --}}
                        <span class="min-w-0">
                            <span class="block truncate text-lg font-semibold leading-6 text-indigo-900 dark:text-indigo-100" x-text="name"></span>
                            <span class="block truncate text-xs font-medium text-indigo-700/80 dark:text-indigo-300/80" data-pin-company>{{ $company }}</span>
                        </span>
                        <button type="button" x-on:click="step = 1; driver = null"
                                class="shrink-0 text-sm font-semibold text-indigo-700 underline-offset-4 hover:underline focus:outline-none focus-visible:ring-4 focus-visible:ring-indigo-200 dark:text-indigo-300">{{ __('Not you?') }}</button>
                    </div>

                    <h2 class="mt-5 text-center text-xl font-bold text-gray-900 dark:text-white">{{ __('Enter your PIN') }}</h2>
                    <p id="pin-help" class="mt-1 text-center text-sm text-gray-500 dark:text-gray-400">{{ __('6 numbers. Your trucker gave it to you.') }}</p>

                    <input type="hidden" name="pin" x-bind:value="pin">

                    {{-- The dots. A refused PIN comes back with the dots flashing red and shaking, the phone buzzing and
                         the message popping in; while the sixth number is being checked they ripple (all of it stops with
                         reduced motion). A correct PIN lands on the trips page, which greets with a green check. --}}
                    <div class="mt-5 flex justify-center gap-3 @if ($errors->has('pin')) pin-dots-shake pin-dots-error @endif" role="img" aria-describedby="pin-help"
                         x-bind:class="busy ? 'pin-dots-busy' : ''"
                         @if ($errors->has('pin')) x-init="navigator.vibrate && navigator.vibrate([90, 50, 90])" @endif
                         x-bind:aria-label="pin.length + ' {{ __('of 6 numbers typed') }}'" data-pin-dots>
                        @for ($i = 0; $i < 6; $i++)
                            <span class="h-3.5 w-3.5 rounded-full border-2 border-indigo-300 transition dark:border-indigo-400/60"
                                  x-bind:class="pin.length > {{ $i }} ? 'scale-110 border-indigo-600 bg-indigo-600 dark:border-indigo-400 dark:bg-indigo-400' : 'bg-transparent'"></span>
                        @endfor
                    </div>

                    <div class="mx-auto mt-6 grid max-w-xs grid-cols-3 justify-items-center gap-x-5 gap-y-4" data-pin-pad>
                        @foreach ([1, 2, 3, 4, 5, 6, 7, 8, 9] as $digit)
                            <button type="button" x-on:click="press('{{ $digit }}')" x-bind:disabled="busy"
                                    class="pin-key">{{ $digit }}</button>
                        @endforeach
                        <span aria-hidden="true"></span>
                        <button type="button" x-on:click="press('0')" x-bind:disabled="busy" class="pin-key">0</button>
                        <button type="button" x-on:click="back()" x-bind:disabled="busy || pin.length === 0" class="pin-key pin-key-quiet" aria-label="{{ __('Delete the last number') }}">
                            <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 5H9l-6 7 6 7h12a1 1 0 0 0 1-1V6a1 1 0 0 0-1-1z" /><path d="M17 9.5l-5 5M12 9.5l5 5" /></svg>
                        </button>
                    </div>

                    <p class="mt-4 h-5 text-center text-sm font-semibold text-indigo-700 dark:text-indigo-300" x-show="busy" x-cloak role="status">{{ __('Signing in…') }}</p>
                </section>
            </template>
        </form>

        <p class="mt-4 text-center text-xs text-gray-400 dark:text-gray-500">{{ __('Your name is not here? Ask your trucker to turn on your sign in.') }}</p>
    @endif
</x-driver-page>
