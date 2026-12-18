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

            @if ($drivers->isEmpty())
                <x-work.empty icon="drivers" :message="__('No drivers yet. Add the first one.')" />
            @else
                <ul data-stagger class="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-3">
                    @foreach ($drivers as $driver)
                        <li class="flex flex-col rounded-2xl bg-white p-4 shadow-card dark:bg-gray-800">
                            <div class="flex items-start justify-between gap-3">
                                <p class="min-w-0 break-words text-lg font-semibold text-gray-900 dark:text-white">{{ $driver->name }}</p>
                                <span class="shrink-0 rounded-full border border-indigo-300 bg-indigo-50 px-2.5 py-0.5 text-xs font-semibold text-indigo-800 dark:border-indigo-400/40 dark:bg-indigo-400/10 dark:text-indigo-200">{{ __($driver->role) }}</span>
                            </div>
                            <p class="mt-1 text-sm text-gray-700 dark:text-gray-300">{{ $driver->mobile ?: __('No mobile number') }}</p>
                            @if ($driver->email)
                                <p class="break-all text-sm text-gray-500 dark:text-gray-400">{{ $driver->email }}</p>
                            @endif
                            @if ($driver->plates !== '')
                                <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('Usual driver of :plates', ['plates' => $driver->plates]) }}</p>
                            @endif

                            @if ($driver->role === 'Driver')
                                @include('drivers.partials.access', ['driver' => $driver, 'link' => $link])
                            @endif

                            <div class="mt-auto flex flex-wrap justify-end gap-2 pt-3">
                                <x-work.dialog name="edit-driver-{{ $driver->id }}" :title="__('Edit driver')" :trigger="__('Edit')" :submit="__('Save')" :action="route('my-drivers.update', $driver->id)">
                                    @method('PUT')
                                    @include('drivers.partials.fields', ['dialog' => 'edit-driver-' . $driver->id, 'driver' => $driver])
                                </x-work.dialog>
                                <form method="POST" action="{{ route('my-drivers.destroy', $driver->id) }}"
                                      data-confirm="{{ __(':name is taken off your list.', ['name' => $driver->name]) }}"
                                      data-confirm-title="{{ __('Remove this driver?') }}" data-confirm-yes="{{ __('Remove') }}" data-confirm-danger>
                                    @csrf
                                    @method('DELETE')
                                    <x-work.button variant="danger">{{ __('Remove') }}</x-work.button>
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
