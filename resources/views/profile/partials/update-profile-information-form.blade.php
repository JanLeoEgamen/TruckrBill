<section>
    <header>
        <h2 class="text-lg font-medium text-gray-900 dark:text-gray-100">
            {{ __('Profile Information') }}
        </h2>

        <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">
            {{ __("Update your account's profile information and email address.") }}
        </p>
    </header>

    <form id="send-verification" method="post" action="{{ route('verification.send') }}">
        @csrf
    </form>

    {{-- novalidate: profile-form.js words the problems itself (and the server checks them all again). --}}
    <form method="post" action="{{ route('profile.update') }}" class="mt-6 space-y-5" novalidate
          x-data="profileForm(
              @js(['first_name' => (string) $user->first_name, 'last_name' => (string) $user->last_name, 'email' => mb_strtolower((string) $user->email)]),
              @js(['first_name' => (string) old('first_name', $user->first_name), 'last_name' => (string) old('last_name', $user->last_name), 'email' => (string) old('email', $user->email)]),
              @js([
                  'first_name_required' => __('Enter your first name.'),
                  'last_name_required' => __('Enter your last name.'),
                  'name_invalid' => __('Use letters, spaces, dots, apostrophes and hyphens only.'),
                  'email_required' => __('Enter your email address.'),
                  'email_invalid' => __('Enter a valid email address, like name@example.com.'),
              ])
          )"
          x-on:submit="submit($event)">
        @csrf
        @method('patch')

        <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
            <div>
                <x-input-label for="first_name" :value="__('First Name')" />
                <x-text-input id="first_name" name="first_name" type="text" class="mt-1 block w-full" :value="old('first_name', $user->first_name)"
                              required maxlength="100" autocomplete="given-name" autocapitalize="words" spellcheck="false"
                              x-model="values.first_name" x-on:input="changed('first_name')" x-on:blur="touched.first_name = true"
                              x-bind:aria-invalid="error('first_name') ? 'true' : null" aria-describedby="first_name_error" />
                <div id="first_name_error">
                    <div x-show="! edited.first_name"><x-input-error class="mt-2" :messages="$errors->get('first_name')" /></div>
                    <p x-cloak x-show="error('first_name')" x-text="error('first_name')" role="alert" class="mt-2 text-sm text-red-600 dark:text-red-400"></p>
                </div>
            </div>

            <div>
                <x-input-label for="last_name" :value="__('Last Name')" />
                <x-text-input id="last_name" name="last_name" type="text" class="mt-1 block w-full" :value="old('last_name', $user->last_name)"
                              required maxlength="100" autocomplete="family-name" autocapitalize="words" spellcheck="false"
                              x-model="values.last_name" x-on:input="changed('last_name')" x-on:blur="touched.last_name = true"
                              x-bind:aria-invalid="error('last_name') ? 'true' : null" aria-describedby="last_name_error" />
                <div id="last_name_error">
                    <div x-show="! edited.last_name"><x-input-error class="mt-2" :messages="$errors->get('last_name')" /></div>
                    <p x-cloak x-show="error('last_name')" x-text="error('last_name')" role="alert" class="mt-2 text-sm text-red-600 dark:text-red-400"></p>
                </div>
            </div>
        </div>

        <div>
            <x-input-label for="email" :value="__('Email')" />
            <x-text-input id="email" name="email" type="email" class="mt-1 block w-full" :value="old('email', $user->email)"
                          required maxlength="255" autocomplete="username" inputmode="email" autocapitalize="none" spellcheck="false"
                          x-model="values.email" x-on:input="changed('email')" x-on:blur="touched.email = true"
                          x-bind:aria-invalid="error('email') ? 'true' : null" aria-describedby="email_hint email_error" />
            <div id="email_error">
                <div x-show="! edited.email"><x-input-error class="mt-2" :messages="$errors->get('email')" /></div>
                <p x-cloak x-show="error('email')" x-text="error('email')" role="alert" class="mt-2 text-sm text-red-600 dark:text-red-400"></p>
            </div>
            <p id="email_hint" class="mt-2 text-xs text-gray-500 dark:text-gray-400">{{ __('This is the address you sign in with and where we send your notifications.') }}</p>

            @if ($user instanceof \Illuminate\Contracts\Auth\MustVerifyEmail && ! $user->hasVerifiedEmail())
                <div>
                    <p class="text-sm mt-2 text-gray-800 dark:text-gray-200">
                        {{ __('Your email address is unverified.') }}

                        <button form="send-verification" class="underline text-sm text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:hover:text-gray-100 rounded-md focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500 dark:focus:ring-offset-gray-800">
                            {{ __('Click here to re-send the verification email.') }}
                        </button>
                    </p>

                    @if (session('status') === 'verification-link-sent')
                        <p class="mt-2 font-medium text-sm text-green-600 dark:text-green-400">
                            {{ __('A new verification link has been sent to your email address.') }}
                        </p>
                    @endif
                </div>
            @endif
        </div>

        {{-- A phone: full width buttons, the main one first under the thumb. --}}
        <div class="flex flex-col-reverse gap-3 sm:flex-row sm:items-center">
            <x-secondary-button x-cloak x-show="dirty" x-on:click="discard()" class="w-full sm:w-auto">{{ __('Discard changes') }}</x-secondary-button>
            <x-primary-button class="w-full sm:w-auto" x-bind:disabled="! dirty">{{ __('Save changes') }}</x-primary-button>

            <p x-cloak x-show="! dirty" class="text-sm text-gray-500 dark:text-gray-400 sm:order-last">{{ __('No changes yet.') }}</p>
        </div>
    </form>
</section>
