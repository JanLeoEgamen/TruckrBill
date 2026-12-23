<section class="space-y-5">
    <header>
        <h2 class="text-lg font-medium text-red-700 dark:text-red-400">
            {{ __('Delete Account') }}
        </h2>

        <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">
            {{ __('Deleting your account closes it: you will no longer be able to sign in. Your account details are kept, and your email address cannot be used to register again.') }}
        </p>
    </header>

    <x-danger-button
        x-data=""
        class="w-full sm:w-auto"
        x-on:click.prevent="$dispatch('open-modal', 'confirm-user-deletion')"
    >{{ __('Delete Account') }}</x-danger-button>

    <x-modal name="confirm-user-deletion" :show="$errors->userDeletion->isNotEmpty()" focusable>
        <form method="post" action="{{ route('profile.destroy') }}" class="p-5 sm:p-6" novalidate>
            @csrf
            @method('delete')

            <h2 class="text-lg font-medium text-gray-900 dark:text-gray-100">
                {{ __('Are you sure you want to delete your account?') }}
            </h2>

            <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">
                {{ __('You will be signed out and will not be able to sign in again. Your account details are kept. Enter your password to confirm.') }}
            </p>

            <div class="mt-6">
                <x-input-label for="delete_account_password" value="{{ __('Password') }}" class="sr-only" />

                <x-password-input id="delete_account_password" name="password" required autocomplete="current-password" placeholder="{{ __('Password') }}" />

                <x-input-error :messages="$errors->userDeletion->get('password')" class="mt-2" />
            </div>

            {{-- A phone: stacked and full width, so neither button is a small target. --}}
            <div class="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                <x-secondary-button class="w-full sm:w-auto" x-on:click="$dispatch('close')">
                    {{ __('Cancel') }}
                </x-secondary-button>

                <x-danger-button class="w-full sm:w-auto">
                    {{ __('Delete Account') }}
                </x-danger-button>
            </div>
        </form>
    </x-modal>
</section>
