<x-app-layout>
    <x-slot name="header">
        <div class="mx-auto flex min-h-11 max-w-[60rem] items-center gap-2">
            <h2 class="text-2xl font-bold tracking-tight text-gray-900 dark:text-white">
                {{ __('Profile') }}
            </h2>
            <x-module-guide />
        </div>
    </x-slot>

    @php
        $card = 'rounded-2xl bg-white p-5 shadow-card sm:p-8 dark:bg-gray-800';
    @endphp

    {{-- A phone: the identity card on top, the forms under it. From lg: the card stays at the left while the
         forms scroll, so the two columns are never left with an empty side. --}}
    <div class="mx-auto grid max-w-5xl grid-cols-1 gap-5 px-4 py-6 sm:px-6 lg:grid-cols-[16rem_minmax(0,1fr)] lg:items-start lg:px-8">
        @include('profile.partials.identity')

        <div data-stagger class="min-w-0 space-y-5">
            <div class="{{ $card }}">
                <div class="max-w-xl">
                    @include('profile.partials.update-profile-information-form')
                </div>
            </div>

            <div class="{{ $card }}">
                <div class="max-w-xl">
                    @include('profile.partials.update-password-form')
                </div>
            </div>

            {{-- A Super Admin account cannot be deleted, so the section is not offered. --}}
            @unless (\App\Models\User::isSuperAdmin((int) auth()->id()))
                <div class="rounded-2xl border border-red-200 bg-white p-5 shadow-card sm:p-8 dark:border-red-900/60 dark:bg-gray-800">
                    <div class="max-w-xl">
                        @include('profile.partials.delete-user-form')
                    </div>
                </div>
            @endunless
        </div>
    </div>
</x-app-layout>
