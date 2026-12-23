<x-app-layout>
    <x-slot name="header">
        {{-- The page is narrow, so the heading sits in a box of the same width. --}}
        <div class="mx-auto max-w-[44rem]">
            <x-page-header title="{{ __('Accounts of :company', ['company' => $trucker->company_name]) }}">
                @if ($trucker->fleet === 'Internal')
                    <x-work.button variant="secondary" :href="route('internal-truckers.index')">{{ __('Back to internal truckers') }}</x-work.button>
                @else
                    <x-work.button variant="secondary" :href="route('truckers.index')">{{ __('Back to truckers') }}</x-work.button>
                @endif
            </x-page-header>
        </div>
    </x-slot>

    <div class="container mx-auto max-w-3xl space-y-4 px-4 py-6 sm:px-6 lg:px-8">
        <x-work.errors />

        <x-work.hint :title="__('Who sees what.')">
            {{ __('These people sign in and see only this company\'s trips and bills while they work for it. An account can belong to several companies: it switches between them in its account menu.') }}
        </x-work.hint>

        @if ($accounts->isEmpty())
            <x-work.empty icon="users" :message="__('No account yet.')" />
        @else
            <ul data-stagger class="space-y-2.5">
                @foreach ($accounts as $account)
                    <li class="flex flex-wrap items-center gap-3 rounded-2xl bg-white px-4 py-3.5 shadow-card sm:px-5 dark:bg-gray-800">
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-indigo-100 text-sm font-bold uppercase text-indigo-800 dark:bg-indigo-400/20 dark:text-indigo-200" aria-hidden="true">{{ mb_substr($account->first_name, 0, 1) . mb_substr($account->last_name, 0, 1) }}</span>
                        <div class="min-w-0 flex-1">
                            <p class="font-medium text-gray-900 dark:text-white">{{ $account->first_name }} {{ $account->last_name }}</p>
                            <p class="break-all text-sm text-gray-500 dark:text-gray-400">{{ $account->email }}</p>
                        </div>
                        <form method="POST" action="{{ route('truckers.accounts.destroy', [$trucker->id, $account->id]) }}"
                              data-confirm="{{ __(':name will no longer see the trips and bills of :company.', ['name' => $account->first_name, 'company' => $trucker->company_name]) }}"
                              data-confirm-title="{{ __('Unlink this account?') }}" data-confirm-yes="{{ __('Unlink') }}" data-confirm-danger>
                            @csrf
                            @method('DELETE')
                            <x-work.button variant="danger">{{ __('Unlink') }}</x-work.button>
                        </form>
                    </li>
                @endforeach
            </ul>
        @endif

        @can('create users')
            <x-work.card :title="__('Invite someone')">
                <p class="mb-3 text-sm text-gray-500 dark:text-gray-400">
                    {{ __('Pick an address saved for this company (its contact, drivers and crew) or type another. They get an email with a sign-up link, and sign in for :company as soon as they register.', ['company' => $trucker->company_name]) }}
                </p>
                <form method="POST" action="{{ route('truckers.accounts.invite', $trucker->id) }}" class="flex flex-wrap gap-2">
                    @csrf
                    <div class="min-w-0 flex-1">
                        <label for="invite-email" class="sr-only">{{ __('Email address') }}</label>
                        <x-ui.email-picker id="invite-email" name="email" :items="$emails" :value="old('email', '')" />
                    </div>
                    <x-work.button>{{ __('Send invite') }}</x-work.button>
                </form>
            </x-work.card>
        @endcan

        <x-work.card :title="__('Link an account')">
            <x-work.steps class="mb-4" :items="[
                __('Add the person on the Users page with the Trucker role (or invite them above).'),
                __('Pick them below and press Link.'),
                __('They sign in and confirm trips and bills for this company.'),
            ]" />

            @if ($free->isEmpty())
                <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('No other account has the Trucker role yet. Do step 1, then come back.') }}</p>
                @can('view users')
                    <x-work.button variant="secondary" :href="route('users.index')" class="mt-3">{{ __('Open Users') }}</x-work.button>
                @endcan
            @else
                <form method="POST" action="{{ route('truckers.accounts.store', $trucker->id) }}" class="flex flex-wrap gap-2">
                    @csrf
                    <div class="min-w-0 flex-1">
                        <select name="user_id" required aria-label="{{ __('Account') }}" class="work-input pr-10">
                            @foreach ($free as $person)
                                <option value="{{ $person->id }}">{{ $person->name }} ({{ $person->email }})</option>
                            @endforeach
                        </select>
                    </div>
                    <x-work.button>{{ __('Link') }}</x-work.button>
                </form>
            @endif
        </x-work.card>
    </div>
</x-app-layout>
