<x-guest-layout :heading="__('Create your account')" :subheading="__('Sign up to get started.')">
    <form method="POST" action="{{ route('register') }}" class="space-y-5">
        @csrf

        @if ($inviteToken)
            <input type="hidden" name="invite_token" value="{{ $inviteToken }}">
        @elseif ($deadInvite)
            <p role="alert" class="rounded-lg bg-red-50 p-3 text-sm text-red-700 dark:bg-red-900/30 dark:text-red-300">
                {{ __('This invitation is no longer valid. Ask for a new one before you sign up.') }}
            </p>
        @endif

        <!-- First and last name -->
        <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
            <div>
                <x-input-label for="first_name" :value="__('First Name')" />
                <x-text-input id="first_name" class="mt-1 block w-full" type="text" name="first_name" :value="old('first_name')" required autofocus autocomplete="given-name" />
                <x-input-error :messages="$errors->get('first_name')" class="mt-2" />
            </div>

            <div>
                <x-input-label for="last_name" :value="__('Last Name')" />
                <x-text-input id="last_name" class="mt-1 block w-full" type="text" name="last_name" :value="old('last_name')" required autocomplete="family-name" />
                <x-input-error :messages="$errors->get('last_name')" class="mt-2" />
            </div>
        </div>

        <!-- Email Address -->
        <div>
            <x-input-label for="email" :value="__('Email')" />
            <x-text-input id="email" class="mt-1 block w-full" type="email" name="email" :value="$invite->email ?? old('email')" :readonly="(bool) $invite" required autocomplete="username" placeholder="name@example.com" />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <!-- Password -->
        <div>
            <x-input-label for="password" :value="__('Password')" />
            <x-password-input id="password" name="password" required autocomplete="new-password" meter />
            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <!-- Confirm Password -->
        <div>
            <x-input-label for="password_confirmation" :value="__('Confirm Password')" />
            <x-password-input id="password_confirmation" name="password_confirmation" required autocomplete="new-password" />
            <x-input-error :messages="$errors->get('password_confirmation')" class="mt-2" />
        </div>

        <x-primary-button class="w-full !py-3">
            {{ __('Create account') }}
        </x-primary-button>

        <p class="text-center text-xs text-gray-500 dark:text-gray-400">
            {{ __('By creating an account you confirm you have read our') }}
            <a href="{{ route('privacy-policy') }}" target="_blank" rel="noopener" class="font-semibold text-gray-900 underline underline-offset-4 dark:text-white">{{ __('Privacy Policy') }}</a>
            {{ __('and agree to our') }}
            <a href="{{ route('terms-of-service') }}" target="_blank" rel="noopener" class="font-semibold text-gray-900 underline underline-offset-4 dark:text-white">{{ __('Terms of Service') }}</a>.
        </p>
    </form>

    {{-- An invited person signs up with Google too: the invite rides along and gives the role, but only
         for the Google account of the invited address (GoogleAuthController). A dead invite gets no button:
         a plain Google sign-up would be a Customer, not what was promised. --}}
    @unless ($deadInvite)
        <x-ui.google-button :invite="$inviteToken" />
    @endunless

    <x-slot name="footer">
        {{ __('Already have an account?') }}
        <a href="{{ route('login') }}" class="font-semibold text-gray-900 underline-offset-4 hover:underline dark:text-white">{{ __('Log in') }}</a>
    </x-slot>
</x-guest-layout>
