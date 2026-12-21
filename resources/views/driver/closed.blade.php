{{-- A phone that is not signed in as a driver, or has just signed out (DriverPassController). Public: it says nothing about anyone. --}}
<x-driver-page :title="__('Driver sign in')">
    <x-slot name="head">
        <meta name="robots" content="noindex, nofollow">
        <meta name="referrer" content="no-referrer">
    </x-slot>

    <x-work.empty class="mt-4" icon="drivers"
                  :message="! empty($signedOut)
                      ? __('You are signed out. To sign in again, open the link your trucker sent you.')
                      : __('You are not signed in. Open the link your trucker sent you, tap your name and type your PIN.')" />
</x-driver-page>
