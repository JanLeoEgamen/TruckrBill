{{-- The company's one driver login link (DriverAccessController). my-drivers.js copies it. --}}
<x-work.card>
    <div class="flex items-start gap-3">
        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full border border-indigo-300 bg-indigo-50 text-indigo-800 dark:border-indigo-400/40 dark:bg-indigo-400/10 dark:text-indigo-200" aria-hidden="true">
            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1" /></svg>
        </span>
        <div class="min-w-0">
            <h3 class="text-base font-semibold text-gray-900 dark:text-white">{{ __('Driver login link') }}</h3>
            <p class="mt-0.5 max-w-3xl text-sm text-gray-500 dark:text-gray-400">
                {{ __('Send this one link to all your drivers (Viber, WhatsApp or text). Each driver taps their name and types the PIN you gave them, then sees their own trips: the stores and addresses, never the rates.') }}
            </p>
        </div>
    </div>

    @if ($link)
        @php($url = route('driver.login', $link))
        <div class="mt-4 flex flex-col gap-2 sm:flex-row sm:items-center">
            <input type="text" readonly value="{{ $url }}" aria-label="{{ __('Driver login link') }}" data-driver-url class="work-input min-w-0 flex-1 truncate">
            <div class="flex gap-2">
                <x-work.button type="button" class="flex-1 sm:flex-none" data-driver-copy>{{ __('Copy link') }}</x-work.button>
                <x-work.button variant="secondary" class="flex-1 sm:flex-none" :href="$url" target="_blank" rel="noopener" data-soft-nav="off">{{ __('Open') }}</x-work.button>
            </div>
        </div>

        <div class="mt-4 flex flex-col gap-2 border-t border-gray-100 pt-4 sm:flex-row sm:items-center sm:justify-between dark:border-gray-700">
            <form method="POST" action="{{ route('my-drivers.link.store') }}"
                  data-confirm="{{ __('The old link stops working. Send the new one to your drivers. Phones that are signed in stay signed in.') }}"
                  data-confirm-title="{{ __('Make a new link?') }}" data-confirm-yes="{{ __('Make new link') }}">
                @csrf
                <x-work.button variant="secondary" class="w-full sm:w-auto">{{ __('New link') }}</x-work.button>
            </form>
            <div class="flex flex-col gap-2 sm:flex-row">
                <form method="POST" action="{{ route('my-drivers.sign-out') }}"
                      data-confirm="{{ __('Every driver has to type the PIN again. Their PINs still work.') }}"
                      data-confirm-title="{{ __('Sign every driver out?') }}" data-confirm-yes="{{ __('Sign out') }}" data-confirm-danger>
                    @csrf
                    <x-work.button variant="danger" class="w-full sm:w-auto">{{ __('Sign everyone out') }}</x-work.button>
                </form>
                <form method="POST" action="{{ route('my-drivers.link.destroy') }}"
                      data-confirm="{{ __('Nobody can sign in with it any more. Phones that are signed in stay signed in. A new link can be made afterwards.') }}"
                      data-confirm-title="{{ __('Turn off the link?') }}" data-confirm-yes="{{ __('Turn off') }}" data-confirm-danger>
                    @csrf
                    @method('DELETE')
                    <x-work.button variant="danger" class="w-full sm:w-auto">{{ __('Turn off link') }}</x-work.button>
                </form>
            </div>
        </div>
    @else
        <form method="POST" action="{{ route('my-drivers.link.store') }}" class="mt-4">
            @csrf
            <x-work.button>{{ __('Create link') }}</x-work.button>
        </form>
    @endif
</x-work.card>
