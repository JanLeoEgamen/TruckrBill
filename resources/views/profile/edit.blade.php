<x-app-layout>
    <x-slot name="header">
        <div class="mx-auto flex min-h-11 max-w-[44rem] items-center gap-2">
            <h2 class="text-2xl font-bold tracking-tight text-gray-900 dark:text-white">
                {{ __('Profile') }}
            </h2>
            <x-module-guide />
        </div>
    </x-slot>

    @php($card = 'rounded-2xl bg-white p-5 shadow-card sm:p-8 dark:bg-gray-800')

    {{-- One centred column, the width the forms need, so neither side is left empty. --}}
    <div data-stagger class="mx-auto max-w-3xl space-y-5 px-4 py-6 sm:px-6 lg:px-8">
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

        {{-- Only while Google Chat notifications are switched on and set up. --}}
        @if ($googleChat)
            <div class="{{ $card }}">
                <div class="max-w-xl">
                    @include('profile.partials.google-chat')
                </div>
            </div>
        @endif

        {{-- A Super Admin account cannot be deleted, so the section is not offered. --}}
        @unless (\App\Models\User::isSuperAdmin((int) auth()->id()))
            <div class="{{ $card }}">
                <div class="max-w-xl">
                    @include('profile.partials.delete-user-form')
                </div>
            </div>
        @endunless
    </div>
</x-app-layout>
