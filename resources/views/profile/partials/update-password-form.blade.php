<section>
    <header>
        <h2 class="text-lg font-medium text-gray-900 dark:text-gray-100">
            {{ __('Update Password') }}
        </h2>

        <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">
            {{ __('Ensure your account is using a long, random password to stay secure.') }}
        </p>
    </header>

    <form method="post" action="{{ route('password.update') }}" class="mt-6 space-y-5" novalidate
          x-data="passwordForm(@js([
              'current_required' => __('Enter your current password.'),
              'next_required' => __('Enter a new password.'),
              'next_weak' => __('Use at least 8 characters with a letter, a number and a special character.'),
              'next_same' => __('Choose a password you are not using now.'),
              'confirm_required' => __('Type the new password again.'),
              'mismatch' => __('The two new passwords do not match.'),
          ]))"
          x-on:input="sync($event)" x-on:focusout="leave($event)" x-on:submit="submit($event)">
        @csrf
        @method('put')

        {{-- Not sent (no name): it only tells the browser's password manager which account this password is for. --}}
        <input type="text" value="{{ $user->email }}" autocomplete="username" readonly tabindex="-1" aria-hidden="true" class="sr-only">

        <div>
            <x-input-label for="update_password_current_password" :value="__('Current Password')" />
            <x-password-input id="update_password_current_password" name="current_password" required autocomplete="current-password" />
            <div x-show="! edited.current_password"><x-input-error :messages="$errors->updatePassword->get('current_password')" class="mt-2" /></div>
            <p x-cloak x-show="error('current_password')" x-text="error('current_password')" role="alert" class="mt-2 text-sm text-red-600 dark:text-red-400"></p>
        </div>

        <div>
            <x-input-label for="update_password_password" :value="__('New Password')" />
            <x-password-input id="update_password_password" name="password" required autocomplete="new-password" meter />
            <div x-show="! edited.password"><x-input-error :messages="$errors->updatePassword->get('password')" class="mt-2" /></div>
            <p x-cloak x-show="error('password')" x-text="error('password')" role="alert" class="mt-2 text-sm text-red-600 dark:text-red-400"></p>
        </div>

        <div>
            <x-input-label for="update_password_password_confirmation" :value="__('Confirm Password')" />
            <x-password-input id="update_password_password_confirmation" name="password_confirmation" required autocomplete="new-password" />
            <div x-show="! edited.password_confirmation"><x-input-error :messages="$errors->updatePassword->get('password_confirmation')" class="mt-2" /></div>
            <p x-cloak x-show="error('password_confirmation')" x-text="error('password_confirmation')" role="alert" class="mt-2 text-sm text-red-600 dark:text-red-400"></p>
        </div>

        <div class="flex">
            <x-primary-button class="w-full sm:w-auto">{{ __('Update password') }}</x-primary-button>
        </div>
    </form>
</section>
