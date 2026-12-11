<x-app-layout>
    <x-slot name="header">
        <x-page-header title="{{ __('Bills') }}">
            @can('process bills')
                <x-work.button variant="secondary" :href="route('bills.bos-export')">{{ __('BOS Excel file') }}</x-work.button>
            @endcan
        </x-page-header>
    </x-slot>

    <div class="container mx-auto max-w-7xl space-y-4 px-4 py-6 sm:px-6 lg:px-8">
        <x-work.errors />

        {{-- The pipeline: how many bills sit at each stage. Press one to see them. --}}
        <nav aria-label="{{ __('Bill stages') }}" class="grid grid-cols-2 gap-3 sm:grid-cols-4 lg:grid-cols-6">
            @foreach (\App\Support\BillFlow::STATUSES as $value => $label)
                @php($selected = $status === $value)
                <a href="{{ route('bills.index', $selected ? [] : ['status' => $value]) }}" @if ($selected) aria-current="true" @endif
                   class="rounded-2xl border px-3 py-3 text-center transition focus:outline-none focus-visible:ring-4 focus-visible:ring-indigo-200 {{ $selected ? 'border-indigo-600 bg-indigo-50 dark:bg-indigo-400/10' : 'border-gray-200 bg-white hover:border-indigo-300 dark:border-gray-700 dark:bg-gray-800' }}">
                    <span class="block text-2xl font-bold tabular-nums text-gray-900 dark:text-white">{{ $counts[$value] ?? 0 }}</span>
                    <span class="block text-xs text-gray-500 dark:text-gray-400">{{ __($label) }}</span>
                </a>
            @endforeach
        </nav>

        <div class="flex flex-wrap items-end justify-between gap-3">
            <form method="GET" action="{{ route('bills.index') }}" class="flex flex-wrap gap-2">
                @if ($status)
                    <input type="hidden" name="status" value="{{ $status }}">
                @endif
                <input type="search" name="search" value="{{ $search }}" placeholder="{{ __('Bill number or trucker') }}" aria-label="{{ __('Bill number or trucker') }}" class="work-input !w-64">
                <x-work.button variant="secondary">{{ __('Search') }}</x-work.button>
            </form>

            @can('generate bills')
                <form method="POST" action="{{ route('bills.generate') }}" class="flex flex-wrap items-center gap-2">
                    @csrf
                    {{-- No first date when older trips are included: the run takes everything up to the last one. --}}
                    @if ($from)
                        <label class="flex items-center gap-2 text-sm text-gray-600 dark:text-gray-300">
                            {{ __('Trips delivered from') }}
                            <input type="date" name="from" value="{{ $from }}" class="work-input !w-44">
                        </label>
                    @endif
                    <label class="flex items-center gap-2 text-sm text-gray-600 dark:text-gray-300">
                        {{ $from ? __('to') : __('Trips delivered up to') }}
                        <input type="date" name="to" value="{{ $to }}" required class="work-input !w-44">
                    </label>
                    <x-work.button>{{ __('Make bills now') }}</x-work.button>
                </form>
            @endcan
        </div>

        @if ($older)
            <p role="status" class="rounded-2xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-800 dark:border-amber-700 dark:bg-amber-900/30 dark:text-amber-200">
                {{ trans_choice(':count closed trip delivered before :date is not billed yet.|:count closed trips delivered before :date are not billed yet.', $older, ['date' => $olderFrom->format('M j')]) }}
                {{ __('To bill them, pick an earlier first date and press Make bills now.') }}
            </p>
        @endif

        <x-work.card class="!p-0">
            <ul class="divide-y divide-gray-100 dark:divide-gray-700">
                @forelse ($bills as $bill)
                    <li>
                        <a href="{{ route('bills.show', $bill->id) }}" class="flex flex-wrap items-center justify-between gap-3 px-5 py-4 transition hover:bg-gray-50 focus:outline-none focus-visible:ring-4 focus-visible:ring-inset focus-visible:ring-indigo-200 dark:hover:bg-gray-700/40">
                            <span class="min-w-0">
                                <span class="block font-semibold text-gray-900 dark:text-white">{{ $bill->number }}</span>
                                <span class="block truncate text-sm text-gray-500 dark:text-gray-400">
                                    {{ $bill->company_name }} · {{ trans_choice(':count trip|:count trips', $bill->trips_count) }}
                                    · {{ \Illuminate\Support\Carbon::parse($bill->period_start)->format('M j') }} – {{ \Illuminate\Support\Carbon::parse($bill->period_end)->format('M j, Y') }}
                                </span>
                            </span>
                            <span class="flex items-center gap-3">
                                <x-work.status :status="$bill->status" :label="\App\Support\BillFlow::STATUSES[$bill->status]" />
                                <span class="w-32 text-right font-semibold tabular-nums text-gray-900 dark:text-white">₱{{ number_format((float) $bill->total, 2) }}</span>
                            </span>
                        </a>
                    </li>
                @empty
                    <li class="px-5 py-6 text-center text-sm text-gray-500 dark:text-gray-400">{{ __('No bills here.') }}</li>
                @endforelse
            </ul>
        </x-work.card>

        {{ $bills->links() }}
    </div>
</x-app-layout>
