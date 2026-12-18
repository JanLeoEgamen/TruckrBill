{{-- The company's one driver login link (DriverAccessController). my-drivers.js copies it. --}}
<x-work.card :title="__('Driver login link')">
    <p class="mb-3 text-sm text-gray-500 dark:text-gray-400">
        {{ __('Send this one link to all your drivers (Viber, WhatsApp or text). Each driver taps their name and types the PIN you gave them, then sees their own trips: the stores and addresses, never the rates.') }}
    </p>

    @if ($link)
        @php($url = route('driver.login', $link))
        <input type="text" readonly value="{{ $url }}" aria-label="{{ __('Driver login link') }}" data-driver-url class="work-input">

        <div class="mt-2 flex flex-wrap gap-2">
            <x-work.button type="button" data-driver-copy>{{ __('Copy link') }}</x-work.button>
            <x-work.button variant="secondary" :href="$url" target="_blank" rel="noopener" data-soft-nav="off">{{ __('Open') }}</x-work.button>
        </div>

        <div class="mt-3 flex flex-wrap gap-2 border-t border-gray-100 pt-3 dark:border-gray-700">
            <form method="POST" action="{{ route('my-drivers.link.store') }}"
                  data-confirm="{{ __('The old link stops working. Send the new one to your drivers. Phones that are signed in stay signed in.') }}"
                  data-confirm-title="{{ __('Make a new link?') }}" data-confirm-yes="{{ __('Make new link') }}">
                @csrf
                <x-work.button variant="secondary">{{ __('New link') }}</x-work.button>
            </form>
            <form method="POST" action="{{ route('my-drivers.sign-out') }}"
                  data-confirm="{{ __('Every driver has to type the PIN again. Their PINs still work.') }}"
                  data-confirm-title="{{ __('Sign every driver out?') }}" data-confirm-yes="{{ __('Sign out') }}" data-confirm-danger>
                @csrf
                <x-work.button variant="danger">{{ __('Sign everyone out') }}</x-work.button>
            </form>
            <form method="POST" action="{{ route('my-drivers.link.destroy') }}"
                  data-confirm="{{ __('Nobody can sign in with it any more. Phones that are signed in stay signed in. A new link can be made afterwards.') }}"
                  data-confirm-title="{{ __('Turn off the link?') }}" data-confirm-yes="{{ __('Turn off') }}" data-confirm-danger>
                @csrf
                @method('DELETE')
                <x-work.button variant="danger">{{ __('Turn off link') }}</x-work.button>
            </form>
        </div>
    @else
        <form method="POST" action="{{ route('my-drivers.link.store') }}">
            @csrf
            <x-work.button>{{ __('Create link') }}</x-work.button>
        </form>
    @endif
</x-work.card>
