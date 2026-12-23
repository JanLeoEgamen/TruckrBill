<x-app-layout>
    <x-slot name="header">
        <x-page-header title="{{ __('My Drivers') }}" />
    </x-slot>

    <div class="container mx-auto max-w-7xl space-y-4 px-4 py-6 sm:px-6 lg:px-8">
        {{-- A refused dialog shows its own errors. --}}
        @unless (old('_dialog'))
            <x-work.errors />
        @endunless

        @if ($company === null)
            <x-work.empty icon="drivers" :message="__('This account is not linked to a trucking company yet. Ask Logistics to link it.')" />
        @else
            <div class="flex flex-wrap items-center justify-between gap-3">
                <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('Drivers and helpers of :company.', ['company' => $company]) }}</p>
                <x-work.dialog name="add-driver" variant="primary" class="max-sm:w-full" :title="__('Add driver')" :action="route('my-drivers.store')">
                    @include('drivers.partials.fields', ['dialog' => 'add-driver', 'driver' => null])
                </x-work.dialog>
            </div>

            @include('drivers.partials.link', ['link' => $link])

            @if ($drivers->contains(fn ($driver) => $driver->role === 'Driver' && ! $driver->has_pin))
                <div class="flex flex-col gap-2 rounded-2xl bg-white p-4 shadow-card sm:flex-row sm:items-center sm:justify-between dark:bg-gray-800">
                    <p class="text-sm text-gray-600 dark:text-gray-300">{{ __('Some drivers have no PIN yet. Give all of them a random one in one go.') }}</p>
                    <form method="POST" action="{{ route('my-drivers.pin.generate') }}"
                          data-confirm="{{ __('Every driver without a PIN gets a random one. Drivers that already have a PIN keep it. You can read each PIN with Show PIN on the card.') }}"
                          data-confirm-title="{{ __('Generate all PINs?') }}" data-confirm-yes="{{ __('Generate') }}">
                        @csrf
                        <x-work.button class="w-full sm:w-auto">{{ __('Generate all PINs') }}</x-work.button>
                    </form>
                </div>
            @endif

            @if ($drivers->isEmpty())
                <x-work.empty icon="drivers" :message="__('No drivers yet. Add the first one.')" />
            @else
                <ul data-stagger class="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-3">
                    @foreach ($drivers as $driver)
                        @php
                            $initials = collect(preg_split('/\s+/', trim($driver->name)))->filter()->take(2)
                                ->map(fn ($word) => mb_strtoupper(mb_substr($word, 0, 1)))->implode('');
                        @endphp
                        <li class="flex flex-col gap-4 rounded-2xl bg-white p-5 shadow-card dark:bg-gray-800">
                            <div class="flex items-center gap-3">
                                <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-full border border-indigo-300 bg-indigo-50 text-sm font-semibold text-indigo-800 dark:border-indigo-400/40 dark:bg-indigo-400/10 dark:text-indigo-200" aria-hidden="true">{{ $initials }}</span>
                                <div class="min-w-0 flex-1">
                                    <p class="break-words text-base font-semibold uppercase leading-tight text-gray-900 dark:text-white">{{ $driver->name }}</p>
                                    <span class="mt-1 inline-block rounded-full border border-indigo-300 bg-indigo-50 px-2.5 py-0.5 text-xs font-semibold text-indigo-800 dark:border-indigo-400/40 dark:bg-indigo-400/10 dark:text-indigo-200">{{ __($driver->role) }}</span>
                                </div>
                            </div>

                            <dl class="space-y-1.5 text-sm">
                                <div class="flex items-center gap-2.5 text-gray-700 dark:text-gray-300">
                                    <svg class="h-4 w-4 shrink-0 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.95.68l1.5 4.5a1 1 0 01-.5 1.2l-2.26 1.13a11 11 0 005.52 5.52l1.13-2.26a1 1 0 011.2-.5l4.5 1.5a1 1 0 01.68.95V19a2 2 0 01-2 2h-1C9.72 21 3 14.28 3 6V5z" /></svg>
                                    <dd class="{{ $driver->mobile ? '' : 'text-gray-400 dark:text-gray-500' }}">{{ $driver->mobile ?: __('No mobile number') }}</dd>
                                </div>
                                @if ($driver->email)
                                    <div class="flex items-center gap-2.5 text-gray-600 dark:text-gray-400">
                                        <svg class="h-4 w-4 shrink-0 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" /></svg>
                                        <dd class="min-w-0 break-all">{{ $driver->email }}</dd>
                                    </div>
                                @endif
                                @if ($driver->plates !== '')
                                    <div class="flex items-center gap-2.5 text-gray-600 dark:text-gray-400">
                                        <svg class="h-4 w-4 shrink-0 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 17a2 2 0 11-4 0 2 2 0 014 0zm10 0a2 2 0 11-4 0 2 2 0 014 0zM13 16V6a1 1 0 00-1-1H4a1 1 0 00-1 1v10m10 0H9m4 0h2m4 0h1v-5l-3-4h-4v9" /></svg>
                                        <dd>{{ __('Usual driver of :plates', ['plates' => $driver->plates]) }}</dd>
                                    </div>
                                @endif
                            </dl>

                            {{-- The sign in panel (a driver only) and the buttons sit at the bottom, so cards in a row line up. --}}
                            @if ($driver->role === 'Driver')
                                @include('drivers.partials.access', ['driver' => $driver, 'link' => $link])
                            @else
                                <div class="mt-auto"></div>
                            @endif

                            <div class="flex gap-2 border-t border-gray-100 pt-4 dark:border-gray-700">
                                <x-work.dialog name="edit-driver-{{ $driver->id }}" class="flex-1" :title="__('Edit driver')" :trigger="__('Edit')" :submit="__('Save')" :action="route('my-drivers.update', $driver->id)">
                                    @method('PUT')
                                    @include('drivers.partials.fields', ['dialog' => 'edit-driver-' . $driver->id, 'driver' => $driver])
                                </x-work.dialog>
                                <form method="POST" action="{{ route('my-drivers.destroy', $driver->id) }}" class="flex-1"
                                      data-confirm="{{ __(':name is taken off your list.', ['name' => $driver->name]) }}"
                                      data-confirm-title="{{ __('Remove this driver?') }}" data-confirm-yes="{{ __('Remove') }}" data-confirm-danger>
                                    @csrf
                                    @method('DELETE')
                                    <x-work.button variant="danger" class="w-full">{{ __('Remove') }}</x-work.button>
                                </form>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        @endif
    </div>

    @push('scripts')
        <x-page-module name="my-drivers" />
    @endpush
</x-app-layout>
