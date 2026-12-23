<x-app-layout>
    <x-slot name="header">
        <x-page-header title="{{ __('Billing Adjustments') }}">
            @if ($canRequest)
                <x-work.button variant="primary" :href="route('adjustments.create')">{{ __('Request an adjustment') }}</x-work.button>
            @endif
        </x-page-header>
    </x-slot>

    <x-approvals-empty flow="Billing adjustments" />

    @php
        $types = \App\Models\BillingAdjustment::TYPES;
        // A status chip keeps the search and the filters; a pill takes one filter off.
        $kept = array_filter(\Illuminate\Support\Arr::except($filters, 'status'));
        $query = array_filter($filters);
        $words = array_filter([
            'type' => $filters['type'] ? __($types[$filters['type']]) : null,
            'trucker' => $filters['trucker'] ? ($truckers[$filters['trucker']] ?? __('Trucker')) : null,
        ]);
        $applied = [];

        foreach ($words as $key => $text) {
            $applied[] = [$text, route('adjustments.index', \Illuminate\Support\Arr::except($query, $key))];
        }
    @endphp

    <div class="container mx-auto max-w-7xl space-y-4 px-4 py-6 sm:px-6 lg:px-8">
        <x-work.errors />

        <x-work.filters :action="route('adjustments.index')" :placeholder="__('Search bill number or trucker…')" :search="$filters['search']"
                        :keep="['status' => $filters['status']]" :applied="$applied"
                        :clear="route('adjustments.index', array_filter(['status' => $filters['status']]))">
            <x-slot:tabs>
                <nav data-chip-row aria-label="{{ __('Adjustment status') }}" class="flex gap-1 overflow-x-auto lg:flex-wrap">
                    <x-work.chip :href="route('adjustments.index', $kept)" :active="! $filters['status']" :count="(int) array_sum($counts)">{{ __('All') }}</x-work.chip>
                    @foreach (\App\Models\BillingAdjustment::STATUSES as $value => $label)
                        <x-work.chip :href="route('adjustments.index', $kept + ['status' => $value])" :active="$filters['status'] === $value" :count="(int) ($counts[$value] ?? 0)">{{ __($label) }}</x-work.chip>
                    @endforeach
                </nav>
            </x-slot:tabs>
            <x-work.field :label="__('Kind')">
                <select name="type" class="work-input pr-10">
                    <option value="">{{ __('All kinds') }}</option>
                    @foreach ($types as $value => $label)
                        <option value="{{ $value }}" @selected($filters['type'] === $value)>{{ __($label) }}</option>
                    @endforeach
                </select>
            </x-work.field>
            @if ($truckers)
                <x-work.field :label="__('Trucker')">
                    <select name="trucker" class="work-input pr-10">
                        <option value="">{{ __('All truckers') }}</option>
                        @foreach ($truckers as $id => $name)
                            <option value="{{ $id }}" @selected($filters['trucker'] === (int) $id)>{{ $name }}</option>
                        @endforeach
                    </select>
                </x-work.field>
            @endif
        </x-work.filters>

        @if ($adjustments->isEmpty())
            @if ($query)
                <x-work.empty icon="bills" :message="__('No adjustments match.')">
                    <x-work.button variant="secondary" :href="route('adjustments.index')">{{ __('Show all adjustments') }}</x-work.button>
                </x-work.empty>
            @else
                <x-work.empty icon="bills" :message="$canRequest ? __('No adjustment requests yet. Press Request an adjustment when a bill is not right.') : __('No adjustment requests.')" />
            @endif
        @else
            <ul data-stagger class="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-3">
                @foreach ($adjustments as $adjustment)
                    @php
                        $negative = $adjustment->type === 'negative';
                        // What it will be once approved: the final amount, else what was asked.
                        $shown = $adjustment->final_amount ?? $adjustment->requested_amount;
                    @endphp
                    {{-- The whole card opens the request: the amount's link is stretched over it. --}}
                    <li class="lift group relative flex flex-col rounded-2xl bg-white p-4 shadow-card hover:shadow-card-lift dark:bg-gray-800">
                        <div class="flex items-center justify-between gap-3">
                            <a href="{{ route('adjustments.show', $adjustment->id) }}" class="text-lg font-semibold tabular-nums after:absolute after:inset-0 after:rounded-2xl focus:outline-none focus-visible:after:ring-4 focus-visible:after:ring-indigo-300 {{ $negative ? 'text-red-600 dark:text-red-400' : 'text-gray-900 dark:text-white' }}">{{ ($negative ? '−' : '+') . '₱' . number_format((float) $shown, 2) }}</a>
                            <x-work.status :status="$adjustment->status" :label="\App\Models\BillingAdjustment::STATUSES[$adjustment->status]" />
                        </div>
                        <p class="mt-1 truncate text-sm text-gray-700 dark:text-gray-300">{{ $adjustment->company_name }} · {{ __('Bill') }} {{ $adjustment->bill_number }}</p>
                        <p class="truncate text-sm text-gray-500 dark:text-gray-400">{{ __($types[$adjustment->type]) }} · {{ \Illuminate\Support\Carbon::parse($adjustment->created_at)->format('M j, Y') }}</p>
                        <p class="mt-2 line-clamp-2 break-words text-sm text-gray-600 dark:text-gray-300">{{ $adjustment->explanation }}</p>
                    </li>
                @endforeach
            </ul>

            {{ $adjustments->links('pagination.numbered') }}
        @endif
    </div>
</x-app-layout>
