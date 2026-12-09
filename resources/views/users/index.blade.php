<x-app-layout>
    <x-slot name="header">
        <x-page-header title="{{ __('Users') }}" action-label="{{ __('Add User') }}" action-id="create-user">
            @can('create users')
                <button type="button" id="invite-users"
                        class="inline-flex items-center gap-2 rounded-full border border-gray-200 bg-white px-4 py-2.5 text-sm font-medium text-gray-700 transition hover:bg-gray-50 focus:outline-none focus:ring-4 focus:ring-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 dark:hover:bg-gray-600 dark:focus:ring-gray-700">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3.75 5.25h16.5v13.5H3.75zM3.75 6l8.25 7.5L20.25 6" /></svg>
                    {{ __('Invite') }}
                </button>
            @endcan
        </x-page-header>
    </x-slot>

    @php
        $label = 'block text-sm font-medium text-gray-700 dark:text-gray-300';
        $input = 'block w-full rounded-xl border border-gray-200 bg-gray-50 px-3.5 py-2.5 text-sm leading-5 text-gray-900 placeholder-gray-400 transition focus:border-gray-900 focus:bg-white focus:outline-none focus:ring-4 focus:ring-gray-200 dark:border-gray-600 dark:bg-gray-700/60 dark:text-white dark:placeholder-gray-400 dark:focus:border-gray-300 dark:focus:bg-gray-700 dark:focus:ring-gray-600';
        // The invite fields outline in the colour theme (the brand scale), not ink.
        $inviteInput = str_replace(
            ['focus:border-gray-900', 'focus:ring-gray-200', 'dark:focus:border-gray-300', 'dark:focus:ring-gray-600'],
            ['focus:border-indigo-500', 'focus:ring-indigo-100', 'dark:focus:border-indigo-400', 'dark:focus:ring-indigo-400/30'],
            $input,
        );
        // A <select> has the input's look; pr-10 keeps the @tailwindcss/forms chevron off the value.
        $select = $input . ' pr-10';
        $th = 'border-b border-gray-100 bg-transparent px-4 py-3 text-left text-[11px] font-semibold uppercase tracking-wider text-gray-500 whitespace-nowrap dark:border-gray-700 dark:text-gray-400';
        $hint = 'mt-1 text-xs text-gray-500 dark:text-gray-400';
        $cancelButton = 'rounded-full border border-gray-200 bg-white px-5 py-2.5 text-sm font-medium text-gray-700 transition hover:bg-gray-50 focus:outline-none focus:ring-4 focus:ring-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 dark:hover:bg-gray-600 dark:focus:ring-gray-700';
        $submitButton = 'rounded-full bg-indigo-600 px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-indigo-700 focus:outline-none focus:ring-4 focus:ring-gray-300 dark:focus:ring-gray-600';
        // pr-10 keeps the @tailwindcss/forms chevron from sitting on the value.
        $filter = 'block w-full rounded-full border border-gray-200 bg-white py-2.5 pl-4 pr-10 text-sm leading-5 text-gray-900 focus:border-gray-900 focus:outline-none focus:ring-4 focus:ring-gray-200 sm:w-auto dark:border-gray-600 dark:bg-gray-700 dark:text-white dark:focus:border-gray-300 dark:focus:ring-gray-600';
    @endphp

    <div class="container mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8">
        <div class="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-card dark:border-gray-700 dark:bg-gray-800">
            {{-- Search, sort and the filter (resources/js/ui/table-toolbar.js). The filter narrows the feed
                 in the browser (no request); it is read by resources/js/pages/users.js. --}}
            <x-ui.table-toolbar :export-title="__('Users')" :views="[]" :sorts="[
                [__('Name: A to Z'), 1, 'asc'],
                [__('Name: Z to A'), 1, 'desc'],
                [__('Email: A to Z'), 2, 'asc'],
            ]">
                <x-ui.filter-field :label="__('Role')">
                    <select id="user-role-filter" aria-label="{{ __('Role') }}" class="{{ $filter }} sm:!w-full">
                        <option value="">{{ __('All roles') }}</option>
                        @foreach ($roleOptions as $roleOption)
                            <option value="{{ $roleOption['name'] }}">{{ $roleOption['name'] }}</option>
                        @endforeach
                    </select>
                </x-ui.filter-field>
            </x-ui.table-toolbar>

            {{-- Rows come from this route's AJAX response (client side table);
                 `data-endpoint` is read by resources/js/pages/users.js. --}}
            <table id="users-table"
                   data-endpoint="{{ route('users.index') }}"
                   class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                <thead class="bg-gray-50/70 dark:bg-gray-900/40">
                    <tr>
                        <th scope="col" data-no-export class="{{ $th }} w-12">#</th>
                        <th scope="col" class="{{ $th }}">{{ __('Name') }}</th>
                        <th scope="col" class="{{ $th }}">{{ __('Email') }}</th>
                        <th scope="col" class="{{ $th }}">{{ __('Roles') }}</th>
                        <th scope="col" data-no-export class="{{ $th }} text-right">{{ __('Actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 bg-white dark:divide-gray-700 dark:bg-gray-800"></tbody>
            </table>
        </div>
    </div>

    {{-- Create drawer --}}
    <x-ui.drawer name="create-user-drawer" placement="right" size="lg">
        <div class="flex items-center justify-between border-b border-gray-100 px-6 py-4 dark:border-gray-700">
            <h3 class="text-lg font-semibold text-gray-900 dark:text-white">{{ __('Create User') }}</h3>
            <button type="button"
                    class="rounded-full border border-gray-200 p-2.5 text-gray-500 transition hover:bg-gray-100 dark:border-gray-600 hover:text-gray-900 focus:outline-none focus:ring-4 focus:ring-gray-200 dark:text-gray-400 dark:hover:bg-gray-700 dark:hover:text-white"
                    x-on:click="show = false">
                <span class="sr-only">{{ __('Close') }}</span>
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 6L6 18M6 6l12 12" />
                </svg>
            </button>
        </div>

        <div class="flex-1 overflow-y-auto p-6">
            <div id="create-user-errors" class="mb-4 hidden rounded-lg bg-red-50 p-3 text-sm text-red-700 dark:bg-red-900/30 dark:text-red-300"></div>

            {{-- The `data-*` attributes carry the page wiring to
                 resources/js/pages/users.js; the copy stays here so __() applies. --}}
            <form id="create-user-form" method="POST" action="{{ route('users.store') }}"
                  data-drawer="create-user-drawer"
                  data-subject-field="first_name last_name"
                  data-confirm-title="{{ __('Confirm Create') }}"
                  data-confirm-message="{{ __('Are you sure you want to create this user?') }}"
                  data-confirm-label="{{ __('Create User') }}"
                  class="space-y-5">
                @csrf

                <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                    <div>
                        <label for="create-user-first-name" class="{{ $label }}">{{ __('First Name') }}</label>
                        <div class="mt-1">
                            <input type="text" name="first_name" id="create-user-first-name" required autocomplete="off"
                                   class="{{ $input }}" placeholder="{{ __('Enter first name') }}">
                        </div>
                    </div>

                    <div>
                        <label for="create-user-last-name" class="{{ $label }}">{{ __('Last Name') }}</label>
                        <div class="mt-1">
                            <input type="text" name="last_name" id="create-user-last-name" required autocomplete="off"
                                   class="{{ $input }}" placeholder="{{ __('Enter last name') }}">
                        </div>
                    </div>
                </div>

                <div>
                    <label for="create-user-email" class="{{ $label }}">{{ __('Email') }}</label>
                    <div class="mt-1">
                        <input type="email" name="email" id="create-user-email" required
                               class="{{ $input }}" placeholder="{{ __('name@example.com') }}">
                    </div>
                </div>

                <div>
                    <label for="create-user-password" class="{{ $label }}">{{ __('Password') }}</label>
                    <div class="mt-1">
                        <input type="password" name="password" id="create-user-password" required autocomplete="new-password"
                               class="{{ $input }}" placeholder="{{ __('At least 8 characters') }}">
                    </div>
                </div>

                <div>
                    <label for="create-user-password-confirmation" class="{{ $label }}">{{ __('Confirm Password') }}</label>
                    <div class="mt-1">
                        <input type="password" name="password_confirmation" id="create-user-password-confirmation" required autocomplete="new-password"
                               class="{{ $input }}" placeholder="{{ __('Repeat the password') }}">
                    </div>
                </div>

                <div>
                    <span class="{{ $label }}">{{ __('Roles') }}</span>
                    <div class="mt-1">
                        <x-ui.checkbox-picker id="create-user-roles" name="roles[]" :items="$grantableRoles"
                                              placeholder="{{ __('Select roles') }}"
                                              search-placeholder="{{ __('Search roles') }}"
                                              empty-text="{{ __('No roles match that search.') }}" />
                        <p class="{{ $hint }}">{{ __('A user without a role cannot open any gated page. Only roles whose access you have yourself are listed.') }}</p>
                    </div>
                </div>

                <div class="flex justify-end gap-3 border-t border-gray-200 pt-4 dark:border-gray-700">
                    <button type="button" class="{{ $cancelButton }}" x-on:click="show = false">{{ __('Cancel') }}</button>
                    <button type="submit" id="create-user-submit" class="{{ $submitButton }}">{{ __('Create User') }}</button>
                </div>
            </form>
        </div>
    </x-ui.drawer>

    {{-- Invite modal: one row (email + role) per person. It creates no account. --}}
    @can('create users')
        <x-ui.modal name="invite-users-modal" size="2xl">
            <div class="flex items-center justify-between border-b border-gray-100 px-6 py-4 dark:border-gray-700">
                <h3 class="text-lg font-semibold text-gray-900 dark:text-white">{{ __('Invite People') }}</h3>
                <button type="button"
                        class="rounded-full border border-gray-200 p-2.5 text-gray-500 transition hover:bg-gray-100 dark:border-gray-600 hover:text-gray-900 focus:outline-none focus:ring-4 focus:ring-gray-200 dark:text-gray-400 dark:hover:bg-gray-700 dark:hover:text-white"
                        x-on:click="show = false">
                    <span class="sr-only">{{ __('Close') }}</span>
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 6L6 18M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <div class="p-6">
                <div id="invite-users-errors" role="alert" class="mb-4 hidden rounded-lg bg-red-50 p-3 text-sm text-red-700 dark:bg-red-900/30 dark:text-red-300"></div>

                {{-- Sent as JSON by users.js: a long list as form fields would be cut off by PHP's max_input_vars. --}}
                <form id="invite-users-form" method="POST" action="{{ route('users.invite') }}" class="space-y-4">
                    @csrf

                    <div class="hidden gap-2 sm:flex" aria-hidden="true">
                        <span class="{{ $label }} flex-1">{{ __('Email address') }}</span>
                        <span class="{{ $label }} w-48">{{ __('Role') }}</span>
                        <span class="w-10"></span>
                    </div>

                    <div id="invite-rows" class="!mt-1 space-y-3 sm:space-y-2"></div>

                    <template id="invite-row">
                        <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
                            <div class="min-w-0 flex-1">
                                <input type="email" data-field="email" maxlength="255" autocomplete="off" aria-label="{{ __('Email address') }}"
                                       class="{{ $inviteInput }}" placeholder="{{ __('name@example.com') }}">
                            </div>
                            <div class="flex items-center gap-2">
                                <div class="flex-1 sm:w-48 sm:flex-none">
                                    <select data-field="role_id" aria-label="{{ __('Role') }}" class="{{ $inviteInput }} pr-10">
                                        <option value="">{{ __('Select a role') }}</option>
                                        @foreach ($grantableRoles as $role)
                                            <option value="{{ $role['id'] }}" @selected($role['name'] === \App\Models\Role::CUSTOMER)>{{ $role['name'] }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <button type="button" data-remove-row
                                        class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full text-gray-400 transition hover:bg-red-50 hover:text-red-600 focus:outline-none focus:ring-4 focus:ring-indigo-300 disabled:invisible dark:hover:bg-red-900/30 dark:focus:ring-indigo-400/30">
                                    <span class="sr-only">{{ __('Remove this person') }}</span>
                                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 6L6 18M6 6l12 12" />
                                    </svg>
                                </button>
                            </div>
                        </div>
                    </template>

                    <button type="button" id="add-invite-row"
                            class="flex w-full items-center justify-center gap-2 rounded-xl border border-dashed border-gray-300 py-2.5 text-sm font-medium text-gray-600 transition hover:bg-gray-50 focus:outline-none focus:ring-4 focus:ring-indigo-300 dark:border-gray-600 dark:text-gray-300 dark:hover:bg-gray-700 dark:focus:ring-indigo-400/30">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.25" d="M12 4v16m8-8H4" />
                        </svg>
                        {{ __('Add another') }}
                    </button>

                    <p class="{{ $hint }}">{{ __('Each person gets a link that works once and expires in 7 days. Inviting an address again replaces its link.') }}</p>

                    <div class="flex justify-end gap-3 border-t border-gray-200 pt-4 dark:border-gray-700">
                        <button type="button" class="{{ $cancelButton }}" x-on:click="show = false">{{ __('Cancel') }}</button>
                        <button type="submit" id="invite-users-submit" data-loading-label="{{ __('Sending...') }}" class="{{ $submitButton }}">{{ __('Send Invites') }}</button>
                    </div>
                </form>

                {{-- Filled by users.js each time the modal opens. --}}
                <section id="pending-invites" data-url="{{ route('invitations.index') }}"
                         data-load-error="{{ __('Unable to load the pending invites.') }}"
                         class="mt-8 border-t border-gray-200 pt-5 dark:border-gray-700">
                    <h4 class="text-sm font-semibold text-gray-900 dark:text-white">{{ __('Pending invites') }}</h4>
                    <p id="pending-invites-status" role="status" data-loading="{{ __('Loading...') }}" data-empty="{{ __('No pending invites.') }}" class="{{ $hint }}"></p>
                    <ul id="pending-invites-list" class="mt-2 divide-y divide-gray-100 dark:divide-gray-700"></ul>

                    <template id="pending-invite-row">
                        <li class="flex flex-wrap items-center justify-between gap-2 py-3">
                            <div class="min-w-0">
                                <p data-field="email" class="break-all text-sm font-medium text-gray-900 dark:text-white"></p>
                                <p data-field="details" class="{{ $hint }}"></p>
                            </div>
                            <div class="flex gap-2">
                                <button type="button" data-invite-action="resend" data-loading-label="{{ __('Sending...') }}"
                                        class="rounded-full border border-gray-300 px-3 py-1.5 text-xs font-medium text-indigo-600 transition hover:bg-indigo-50 focus:outline-none focus:ring-2 focus:ring-indigo-300 dark:border-gray-500 dark:text-indigo-400 dark:hover:bg-indigo-900/30">{{ __('Resend') }}</button>
                                <button type="button" data-invite-action="cancel" data-loading-label="{{ __('Cancelling...') }}" data-confirm-label="{{ __('Confirm cancel') }}"
                                        class="rounded-full border border-red-200 px-3 py-1.5 text-xs font-medium text-red-600 transition hover:bg-red-50 focus:outline-none focus:ring-2 focus:ring-red-300 dark:border-red-900 dark:text-red-400 dark:hover:bg-red-900/30">{{ __('Cancel invite') }}</button>
                            </div>
                        </li>
                    </template>
                </section>
            </div>
        </x-ui.modal>
    @endcan

    {{-- Edit drawer --}}
    <x-ui.drawer name="edit-user-drawer" placement="right" size="lg">
        <div class="flex items-center justify-between border-b border-gray-100 px-6 py-4 dark:border-gray-700">
            <h3 class="text-lg font-semibold text-gray-900 dark:text-white">{{ __('Edit User') }}</h3>
            <button type="button"
                    class="rounded-full border border-gray-200 p-2.5 text-gray-500 transition hover:bg-gray-100 dark:border-gray-600 hover:text-gray-900 focus:outline-none focus:ring-4 focus:ring-gray-200 dark:text-gray-400 dark:hover:bg-gray-700 dark:hover:text-white"
                    x-on:click="show = false">
                <span class="sr-only">{{ __('Close') }}</span>
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 6L6 18M6 6l12 12" />
                </svg>
            </button>
        </div>

        <div class="flex-1 overflow-y-auto p-6">
            <div id="edit-user-errors" class="mb-4 hidden rounded-lg bg-red-50 p-3 text-sm text-red-700 dark:bg-red-900/30 dark:text-red-300"></div>

            <form id="edit-user-form" method="POST" action=""
                  data-drawer="edit-user-drawer"
                  data-load-error="{{ __('Unable to load this user.') }}"
                  data-subject-field="first_name last_name"
                  data-confirm-title="{{ __('Confirm Update') }}"
                  data-confirm-message="{{ __('Are you sure you want to save the changes to this user?') }}"
                  data-confirm-label="{{ __('Update User') }}"
                  class="space-y-5">
                @csrf
                @method('PUT')

                <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                    <div>
                        <label for="edit-user-first-name" class="{{ $label }}">{{ __('First Name') }}</label>
                        <div class="mt-1">
                            <input type="text" name="first_name" id="edit-user-first-name" required autocomplete="off"
                                   class="{{ $input }}" placeholder="{{ __('Enter first name') }}">
                        </div>
                    </div>

                    <div>
                        <label for="edit-user-last-name" class="{{ $label }}">{{ __('Last Name') }}</label>
                        <div class="mt-1">
                            <input type="text" name="last_name" id="edit-user-last-name" required autocomplete="off"
                                   class="{{ $input }}" placeholder="{{ __('Enter last name') }}">
                        </div>
                    </div>
                </div>

                <div>
                    <label for="edit-user-email" class="{{ $label }}">{{ __('Email') }}</label>
                    <div class="mt-1">
                        <input type="email" name="email" id="edit-user-email" required
                               class="{{ $input }}" placeholder="{{ __('name@example.com') }}">
                    </div>
                </div>

                <div>
                    <label for="edit-user-password" class="{{ $label }}">{{ __('Password') }}</label>
                    <div class="mt-1">
                        <input type="password" name="password" id="edit-user-password" autocomplete="new-password"
                               class="{{ $input }}" placeholder="{{ __('Leave blank to keep the current password') }}">
                        <p class="{{ $hint }}">{{ __('Leave both password fields blank to keep the current password.') }}</p>
                    </div>
                </div>

                <div>
                    <label for="edit-user-password-confirmation" class="{{ $label }}">{{ __('Confirm Password') }}</label>
                    <div class="mt-1">
                        <input type="password" name="password_confirmation" id="edit-user-password-confirmation" autocomplete="new-password"
                               class="{{ $input }}" placeholder="{{ __('Repeat the new password') }}">
                    </div>
                </div>

                <div>
                    <span class="{{ $label }}">{{ __('Roles') }}</span>
                    <div class="mt-1">
                        <x-ui.checkbox-picker id="edit-user-roles" name="roles[]" :items="$grantableRoles"
                                              placeholder="{{ __('Select roles') }}"
                                              search-placeholder="{{ __('Search roles') }}"
                                              empty-text="{{ __('No roles match that search.') }}" />
                        <p class="{{ $hint }}">{{ __('Only roles whose access you have yourself are listed. You cannot change your own roles.') }}</p>
                    </div>
                </div>

                <div class="flex justify-end gap-3 border-t border-gray-200 pt-4 dark:border-gray-700">
                    <button type="button" class="{{ $cancelButton }}" x-on:click="show = false">{{ __('Cancel') }}</button>
                    <button type="submit" id="edit-user-submit" class="{{ $submitButton }}">{{ __('Update User') }}</button>
                </div>
            </form>
        </div>
    </x-ui.drawer>

    {{-- View drawer: read only. resources/js/pages/users.js fills it from the same
         endpoint the edit drawer loads. --}}
    <x-ui.drawer name="view-user-drawer" placement="right" size="lg">
        <div class="flex items-center justify-between border-b border-gray-100 px-6 py-4 dark:border-gray-700">
            <h3 class="flex items-center gap-2 text-lg font-semibold text-gray-900 dark:text-white">
                {{ __('User Details') }}
                <span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-600 dark:bg-gray-700 dark:text-gray-300">{{ __('View only') }}</span>
            </h3>
            <button type="button"
                    class="rounded-full border border-gray-200 p-2.5 text-gray-500 transition hover:bg-gray-100 dark:border-gray-600 hover:text-gray-900 focus:outline-none focus:ring-4 focus:ring-gray-200 dark:text-gray-400 dark:hover:bg-gray-700 dark:hover:text-white"
                    x-on:click="show = false">
                <span class="sr-only">{{ __('Close') }}</span>
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 6L6 18M6 6l12 12" />
                </svg>
            </button>
        </div>

        <div class="flex-1 overflow-y-auto p-6">
            <div id="view-user-errors" class="mb-4 hidden rounded-lg bg-red-50 p-3 text-sm text-red-700 dark:bg-red-900/30 dark:text-red-300"></div>

            <dl class="space-y-3.5">
                <div>
                    <dt class="{{ $label }}">{{ __('Name') }}</dt>
                    <dd id="view-user-name" class="mt-1 text-sm text-gray-900 dark:text-white"></dd>
                </div>
                <div>
                    <dt class="{{ $label }}">{{ __('Email') }}</dt>
                    <dd id="view-user-email" class="mt-1 text-sm text-gray-900 dark:text-white"></dd>
                </div>
                <div>
                    <dt class="{{ $label }}">{{ __('Roles') }}</dt>
                    <dd id="view-user-roles" class="mt-1 text-sm text-gray-700 dark:text-gray-300"></dd>
                </div>
            </dl>
        </div>

        <div class="flex justify-end gap-3 border-t border-gray-100 px-6 py-4 dark:border-gray-700">
            <button type="button" class="{{ $cancelButton }}" x-on:click="show = false">{{ __('Close') }}</button>
        </div>
    </x-ui.drawer>

    <x-delete-confirmation-modal
        title="{{ __('Confirm Delete') }}"
        message="{{ __('Are you sure you want to delete this user? This will soft-delete the account.') }}"
        confirm-label="{{ __('Delete') }}"
    />

    <x-edit-confirmation-modal
        title="{{ __('Confirm Create') }}"
        message="{{ __('Are you sure you want to create this user?') }}"
        confirm-label="{{ __('Create User') }}"
    />

    @push('scripts')
        {{-- Page behaviour lives in resources/js/pages/users.js; started by resources/js/ui/soft-nav.js. --}}
        <x-page-module name="users" />
    @endpush
</x-app-layout>
