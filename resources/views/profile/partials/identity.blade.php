@php
    // The same two letters as the account menu.
    $initials = mb_strtoupper(mb_substr((string) $user->first_name, 0, 1)) . mb_strtoupper(mb_substr((string) $user->last_name, 0, 1));
    $chip = 'inline-flex items-center rounded-full bg-gray-100 px-2.5 py-1 text-xs font-medium text-gray-700 dark:bg-gray-700 dark:text-gray-200';
@endphp

{{-- Who is signed in: a glance at what the rest of the app knows about this account. Read only. --}}
<aside class="rounded-2xl bg-white p-5 shadow-card dark:bg-gray-800 lg:sticky lg:top-24" aria-label="{{ __('Your account') }}">
    <div class="flex items-center gap-4 lg:flex-col lg:text-center">
        <span class="flex h-16 w-16 flex-shrink-0 items-center justify-center rounded-full bg-accent text-xl font-bold text-accent-on lg:h-20 lg:w-20 lg:text-2xl" aria-hidden="true">{{ $initials }}</span>

        <div class="min-w-0">
            <p class="truncate text-lg font-semibold text-gray-900 dark:text-white">{{ $user->name }}</p>
            <p class="truncate text-sm text-gray-500 dark:text-gray-400" title="{{ $user->email }}">{{ $user->email }}</p>
        </div>
    </div>

    <dl class="mt-5 space-y-4 border-t border-gray-100 pt-5 text-sm dark:border-gray-700">
        <div>
            <dt class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">{{ trans_choice('Role|Roles', max(count($roles), 1)) }}</dt>
            <dd class="mt-1.5 flex flex-wrap gap-1.5">
                @forelse ($roles as $role)
                    <span class="{{ $chip }}">{{ $role }}</span>
                @empty
                    <span class="text-gray-500 dark:text-gray-400">{{ __('No role yet') }}</span>
                @endforelse
            </dd>
        </div>

        @if ($companies->isNotEmpty())
            <div>
                <dt class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">{{ trans_choice('Company|Companies', $companies->count()) }}</dt>
                <dd class="mt-1.5 flex flex-wrap gap-1.5">
                    @foreach ($companies as $company)
                        <span class="{{ $chip }}">{{ $company->company_name }}</span>
                    @endforeach
                </dd>
            </div>
        @endif

        @if ($user->created_at)
            <div>
                <dt class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">{{ __('Member since') }}</dt>
                <dd class="mt-1 text-gray-900 dark:text-gray-100">{{ $user->created_at->format('F j, Y') }}</dd>
            </div>
        @endif
    </dl>
</aside>
