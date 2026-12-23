<x-app-layout>
    <x-slot name="header">
        <x-page-header title="{{ __('Approval Matrix') }}" />
    </x-slot>

    <div class="container mx-auto max-w-4xl space-y-5 px-4 py-6 sm:px-6 lg:px-8">
        <p class="text-sm text-gray-600 dark:text-gray-300">
            {{ __('Pick the people who give each approval. Anyone on a level can give it, and is told when something waits for it. A change takes effect at once, also for bills and reports already waiting. A Super Admin can always give any approval. Nobody approves a bill they changed themselves, or an incident report they filed.') }}
        </p>

        @php
            $flows = collect($levels)->map(fn ($definition, $key) => $definition + ['key' => $key])->groupBy('flow');
        @endphp

        @foreach ($flows as $flow => $group)
            <h2 class="pt-2 text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">{{ __($flow) }}</h2>

            @foreach ($group as $definition)
                @php
                    $key = $definition['key'];
                    $selected = $matrix[$key] ?? [];
                    $canEdit = in_array($key, $editable, true);
                @endphp

                <x-work.card :title="__($definition['label'])">
                    <form method="POST" action="{{ route('approvals.update', $key) }}" class="space-y-3">
                        @csrf
                        @method('PUT')

                        <p class="text-sm text-gray-500 dark:text-gray-400">{{ __($definition['about']) }}</p>

                        @if (! $canEdit)
                            <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('You do not give this approval, so you cannot change who does.') }}</p>
                        @endif

                        @php
                            $pickable = $eligible[$key] ?? [];
                            $lost = array_values(array_diff($selected, $pickable));
                        @endphp

                        <div class="max-h-56 overflow-y-auto rounded-xl border border-gray-200 p-2 dark:border-gray-700">
                            @forelse ($pickable as $id)
                                @php $person = $people[$id] ?? null; @endphp
                                @continue(! $person)
                                <label class="flex min-h-11 items-center gap-3 rounded-lg px-2 hover:bg-gray-50 dark:hover:bg-gray-700/50">
                                    <input type="checkbox" name="users[]" value="{{ $person['id'] }}" @checked(in_array($person['id'], $selected, true)) @disabled(! $canEdit)
                                        class="h-5 w-5 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                                    <span class="min-w-0 flex-1 truncate text-sm text-gray-900 dark:text-white">{{ $person['name'] }}</span>
                                    <span class="hidden truncate text-xs text-gray-500 sm:block dark:text-gray-400">{{ $person['email'] }}</span>
                                </label>
                            @empty
                                <p class="p-2 text-sm text-gray-500 dark:text-gray-400">
                                    {{ __('Nobody can be picked yet: nobody holds both :permission and :view. Give them on the Roles page.', ['permission' => \App\Support\Approvals::permissionOf($key), 'view' => \App\Support\Approvals::requires($key)]) }}
                                </p>
                            @endforelse
                        </div>

                        @if ($lost)
                            <p class="text-sm font-medium text-amber-700 dark:text-amber-400" data-approvals-lost>
                                {{ __('No longer able to approve (the permission was taken away), so not counted, and dropped when you save:') }}
                                {{ collect($lost)->map(fn ($id) => $people[$id]['name'] ?? __('a removed account'))->implode(', ') }}.
                            </p>
                        @endif
                        @if (empty($effective[$key] ?? []))
                            <p class="text-sm font-medium text-amber-700 dark:text-amber-400">{{ __('Nobody is picked, so only a Super Admin can give this approval and nobody is told when it waits.') }}</p>
                        @endif

                        @if ($canEdit)
                            <x-work.button>{{ __('Save') }}</x-work.button>
                        @endif
                    </form>
                </x-work.card>
            @endforeach
        @endforeach
    </div>
</x-app-layout>
