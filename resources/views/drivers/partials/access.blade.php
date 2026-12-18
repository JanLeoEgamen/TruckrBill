{{-- One driver's sign in, on their card: whether they have a PIN, and the buttons for it (DriverAccessController).
     The PIN is never shown: only set. --}}
<div class="mt-3 rounded-2xl border border-gray-100 p-3 dark:border-gray-700">
    <div class="flex flex-wrap items-center justify-between gap-2">
        @if ($driver->has_pin)
            <span class="rounded-full border border-indigo-300 bg-indigo-50 px-2.5 py-0.5 text-xs font-semibold text-indigo-800 dark:border-indigo-400/40 dark:bg-indigo-400/10 dark:text-indigo-200">{{ __('Can sign in') }}</span>
            @if ($driver->locked)
                <span class="rounded-full border border-amber-300 bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-800 dark:border-amber-400/40 dark:bg-amber-400/10 dark:text-amber-200">{{ __('Locked: too many wrong tries') }}</span>
            @endif
        @else
            <span class="rounded-full bg-gray-100 px-2.5 py-0.5 text-xs font-semibold text-gray-600 dark:bg-gray-700 dark:text-gray-300">{{ __('No sign in') }}</span>
        @endif
    </div>

    @if ($driver->has_pin)
        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
            {{ $driver->last_sign_in_at ? __('Last signed in :when', ['when' => \Illuminate\Support\Carbon::parse($driver->last_sign_in_at)->format('M j, g:i A')]) : __('Has not signed in yet.') }}
        </p>
    @endif

    <div class="mt-2 flex flex-wrap gap-2">
        <x-work.dialog name="pin-driver-{{ $driver->id }}" :title="$driver->has_pin ? __('Change PIN') : __('Give a PIN')"
                       :trigger="$driver->has_pin ? __('Change PIN') : __('Give a PIN')" :submit="__('Save PIN')"
                       :action="route('my-drivers.pin.update', $driver->id)"
                       :intro="$link ? __(':name signs in with this PIN. You will not see it again, so tell it to the driver. Changing it signs the driver out.', ['name' => $driver->name]) : __('Make the login link above first, so the driver has somewhere to sign in.')">
            @method('PUT')
            <x-work.field :label="__('PIN (4 to 6 numbers)')" :hint="__('Type your own, or press Generate for a random one. Tell it to the driver before you save.')">
                {{-- Plain text on purpose: you read it out to the driver. It is never filled back in. my-drivers.js makes the random one. --}}
                <span class="flex gap-2">
                    <input type="text" name="pin" inputmode="numeric" pattern="[0-9]*" minlength="4" maxlength="6" required autocomplete="off" data-pin-input class="work-input min-w-0 flex-1 font-semibold tracking-widest">
                    <x-work.button type="button" variant="secondary" data-pin-generate>{{ __('Generate') }}</x-work.button>
                </span>
            </x-work.field>
        </x-work.dialog>

        @if ($driver->locked)
            <form method="POST" action="{{ route('my-drivers.pin.unlock', $driver->id) }}">
                @csrf
                <x-work.button variant="secondary">{{ __('Unlock') }}</x-work.button>
            </form>
        @endif

        @if ($driver->has_pin)
            <form method="POST" action="{{ route('my-drivers.pin.destroy', $driver->id) }}"
                  data-confirm="{{ __(':name will be signed out and can no longer sign in.', ['name' => $driver->name]) }}"
                  data-confirm-title="{{ __('Turn off sign in?') }}" data-confirm-yes="{{ __('Turn off') }}" data-confirm-danger>
                @csrf
                @method('DELETE')
                <x-work.button variant="danger">{{ __('Turn off') }}</x-work.button>
            </form>
        @endif
    </div>
</div>
