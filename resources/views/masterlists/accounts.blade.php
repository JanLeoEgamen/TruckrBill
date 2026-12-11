<x-app-layout>
    <x-slot name="header">
        <x-page-header title="{{ __('Accounts of :company', ['company' => $trucker->company_name]) }}">
            <x-work.button variant="secondary" :href="route('truckers.index')">{{ __('All truckers') }}</x-work.button>
        </x-page-header>
    </x-slot>

    <div class="container mx-auto max-w-3xl space-y-4 px-4 py-6 sm:px-6 lg:px-8">
        <x-work.errors />

        <x-work.card>
            <p class="mb-2 text-sm text-gray-500 dark:text-gray-400">{{ __('These people sign in and see only this company\'s trips and bills.') }}</p>

            <ul class="divide-y divide-gray-100 dark:divide-gray-700">
                @forelse ($accounts as $account)
                    <li class="flex flex-wrap items-center justify-between gap-3 py-3">
                        <div>
                            <p class="font-medium text-gray-900 dark:text-white">{{ $account->first_name }} {{ $account->last_name }}</p>
                            <p class="text-sm text-gray-500 dark:text-gray-400">{{ $account->email }}</p>
                        </div>
                        <form method="POST" action="{{ route('truckers.accounts.destroy', [$trucker->id, $account->id]) }}">
                            @csrf
                            @method('DELETE')
                            <x-work.button variant="danger">{{ __('Unlink') }}</x-work.button>
                        </form>
                    </li>
                @empty
                    <li class="py-3 text-sm text-gray-500 dark:text-gray-400">{{ __('No account yet.') }}</li>
                @endforelse
            </ul>
        </x-work.card>

        <x-work.card :title="__('Link an account')">
            @if ($free->isEmpty())
                <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('No free account has the Trucker role. Add the person on the Users page (or invite them) with that role, then come back.') }}</p>
            @else
                <form method="POST" action="{{ route('truckers.accounts.store', $trucker->id) }}" class="flex flex-wrap gap-2">
                    @csrf
                    <select name="user_id" required aria-label="{{ __('Account') }}" class="work-input !w-80 pr-10">
                        @foreach ($free as $person)
                            <option value="{{ $person->id }}">{{ $person->name }} ({{ $person->email }})</option>
                        @endforeach
                    </select>
                    <x-work.button>{{ __('Link') }}</x-work.button>
                </form>
            @endif
        </x-work.card>
    </div>
</x-app-layout>
