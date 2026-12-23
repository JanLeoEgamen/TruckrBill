{{-- One driver's sign in, on their card: whether they have a PIN, and the buttons for it (DriverAccessController).
     The PIN is only shown on request (Show PIN). It sits at the bottom of the card (mt-auto), so a row of cards lines up
     whatever each one has above it. --}}
<div class="mt-auto rounded-xl bg-gray-50 p-3 dark:bg-gray-900/40">
    <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1">
        <div class="flex flex-wrap items-center gap-2">
            @if ($driver->has_pin)
                <span class="rounded-full border border-indigo-300 bg-indigo-50 px-2.5 py-0.5 text-xs font-semibold text-indigo-800 dark:border-indigo-400/40 dark:bg-indigo-400/10 dark:text-indigo-200">{{ __('Can sign in') }}</span>
                @if ($driver->locked)
                    <span class="rounded-full border border-amber-300 bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-800 dark:border-amber-400/40 dark:bg-amber-400/10 dark:text-amber-200">{{ __('Locked: too many wrong tries') }}</span>
                @endif
            @else
                <span class="rounded-full bg-gray-200 px-2.5 py-0.5 text-xs font-semibold text-gray-600 dark:bg-gray-700 dark:text-gray-300">{{ __('No sign in') }}</span>
            @endif
        </div>

        @if ($driver->has_pin)
            <p class="text-xs text-gray-500 dark:text-gray-400">
                {{ $driver->last_sign_in_at ? __('Last signed in :when', ['when' => \Illuminate\Support\Carbon::parse($driver->last_sign_in_at)->format('M j, g:i A')]) : __('Has not signed in yet.') }}
            </p>
        @endif
    </div>

    @if ($driver->has_pin)
        {{-- The PIN is not in this page: Show PIN asks for it (my-drivers.js) and Hide PIN throws it away again. --}}
        <div class="mt-3 flex items-center justify-between gap-3 rounded-lg border border-gray-200 bg-white px-3 py-2 dark:border-gray-700 dark:bg-gray-800">
            <p class="text-sm text-gray-600 dark:text-gray-300">
                {{ __('PIN') }}
                <span class="ml-1.5 font-semibold tracking-widest text-gray-900 dark:text-white" data-pin-text aria-live="polite">{{ $driver->pin_visible ? '••••••' : __('Not saved') }}</span>
            </p>
            @if ($driver->pin_visible)
                <button type="button" class="text-sm font-semibold text-indigo-700 hover:underline dark:text-indigo-300"
                        data-pin-reveal="{{ route('my-drivers.pin.reveal', $driver->id) }}" data-show="{{ __('Show PIN') }}" data-hide="{{ __('Hide PIN') }}" aria-pressed="false">{{ __('Show PIN') }}</button>
            @else
                <span class="text-xs text-gray-500 dark:text-gray-400">{{ __('Press Change PIN to see it here.') }}</span>
            @endif
        </div>
    @endif

    <div class="mt-3 flex flex-wrap gap-2">
        <x-work.dialog name="pin-driver-{{ $driver->id }}" :title="$driver->has_pin ? __('Change PIN') : __('Give a PIN')"
                       :trigger="$driver->has_pin ? __('Change PIN') : __('Give a PIN')" :submit="__('Save PIN')"
                       :action="route('my-drivers.pin.update', $driver->id)"
                       class="flex-1"
                       :intro="$link ? __(':name signs in with this PIN. You can see it again with Show PIN on the card. Changing it signs the driver out.', ['name' => $driver->name]) : __('Make the login link above first, so the driver has somewhere to sign in.')">
            @method('PUT')
            <x-work.field :label="__('PIN (6 numbers)')" :hint="__('Type your own, or press Generate for a random one. Tell it to the driver before you save.')">
                {{-- Plain text on purpose: you read it out to the driver. It is never filled back in. my-drivers.js makes the random one. --}}
                <span class="flex gap-2">
                    <input type="text" name="pin" inputmode="numeric" pattern="[0-9]{6}" minlength="6" maxlength="6" required autocomplete="off" data-pin-input class="work-input min-w-0 flex-1 font-semibold tracking-widest">
                    <x-work.button type="button" variant="secondary" data-pin-generate>{{ __('Generate') }}</x-work.button>
                </span>
            </x-work.field>
        </x-work.dialog>

        @if ($driver->locked)
            <form method="POST" action="{{ route('my-drivers.pin.unlock', $driver->id) }}" class="flex-1">
                @csrf
                <x-work.button variant="secondary" class="w-full">{{ __('Unlock') }}</x-work.button>
            </form>
        @endif

        @if ($driver->has_pin)
            <form method="POST" action="{{ route('my-drivers.pin.destroy', $driver->id) }}" class="flex-1"
                  data-confirm="{{ __(':name will be signed out and can no longer sign in.', ['name' => $driver->name]) }}"
                  data-confirm-title="{{ __('Turn off sign in?') }}" data-confirm-yes="{{ __('Turn off') }}" data-confirm-danger>
                @csrf
                @method('DELETE')
                <x-work.button variant="danger" class="w-full">{{ __('Turn off') }}</x-work.button>
            </form>
        @endif
    </div>
</div>
