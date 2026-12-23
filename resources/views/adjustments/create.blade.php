<x-app-layout>
    <x-slot name="header">
        <x-page-header title="{{ __('Request an adjustment') }}">
            <x-work.button variant="secondary" :href="route('adjustments.index')">{{ __('Back to adjustments') }}</x-work.button>
        </x-page-header>
    </x-slot>

    <div class="container mx-auto max-w-2xl space-y-4 px-4 py-6 sm:px-6 lg:px-8">
        <x-work.errors />

        <x-work.hint :title="__('How it works.')">{{ __('Tell us what is wrong with an earlier bill and how much to add or take off. Approver 01 reviews it, then Approver 02 sets the final amount, which may differ from yours. The approved amount goes on your next bill, once.') }}</x-work.hint>

        @if ($bills->isEmpty())
            <x-work.empty icon="bills" :message="__('You have no bill to ask an adjustment on yet.')" />
        @else
            <x-work.card>
                <form method="POST" action="{{ route('adjustments.store') }}" class="space-y-4">
                    @csrf

                    <x-work.field :label="__('Which bill is it about?')">
                        <select name="bill_id" required class="work-input pr-10">
                            <option value="">{{ __('Pick a bill') }}</option>
                            @foreach ($bills as $bill)
                                <option value="{{ $bill->id }}" @selected((int) $billId === (int) $bill->id)>{{ $bill->number }} · {{ \Illuminate\Support\Carbon::parse($bill->period_start)->format('M j') }} – {{ \Illuminate\Support\Carbon::parse($bill->period_end)->format('M j, Y') }}{{ $bill->charging_company ? ' · ' . $bill->charging_company : '' }}</option>
                            @endforeach
                        </select>
                    </x-work.field>

                    <x-work.field :label="__('Which trip? (optional)')" :hint="__('Only a trip of the bill you picked.')">
                        <select name="trip_id" class="work-input pr-10">
                            <option value="">{{ __('No particular trip') }}</option>
                            @foreach ($bills as $bill)
                                @if ($trips->has($bill->id))
                                    <optgroup label="{{ __('Bill') }} {{ $bill->number }}">
                                        @foreach ($trips[$bill->id] as $trip)
                                            <option value="{{ $trip->id }}" @selected((int) old('trip_id') === (int) $trip->id)>{{ substr($trip->delivery_date, 0, 10) }} · {{ $trip->plate_number }}</option>
                                        @endforeach
                                    </optgroup>
                                @endif
                            @endforeach
                        </select>
                    </x-work.field>

                    <fieldset>
                        <legend class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300">{{ __('What do you ask for?') }}</legend>
                        <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                            @foreach (\App\Models\BillingAdjustment::TYPES as $value => $label)
                                <label class="flex min-h-11 items-center gap-3 rounded-xl border border-gray-200 px-3 dark:border-gray-700">
                                    <input type="radio" name="type" value="{{ $value }}" required @checked(old('type', 'positive') === $value) class="h-5 w-5 border-gray-300 text-indigo-600 focus:ring-indigo-500">
                                    <span class="text-sm text-gray-900 dark:text-white">{{ __($label) }}</span>
                                </label>
                            @endforeach
                        </div>
                    </fieldset>

                    <x-work.field :label="__('Amount (₱)')" :hint="__('The amount you ask for, without a sign. The kind above says if it is added or taken off.')">
                        <input type="number" name="amount" required min="0.01" max="99999999" step="0.01" inputmode="decimal" value="{{ old('amount') }}" class="work-input">
                    </x-work.field>

                    <x-work.field :label="__('Why? What is different from the bill?')">
                        <textarea name="explanation" required maxlength="{{ \App\Models\BillingAdjustment::EXPLANATION_MAX }}" rows="5" class="work-input">{{ old('explanation') }}</textarea>
                    </x-work.field>

                    <div class="flex flex-wrap justify-end gap-3">
                        <x-work.button variant="secondary" :href="route('adjustments.index')">{{ __('Cancel') }}</x-work.button>
                        <x-work.button variant="primary">{{ __('Send request') }}</x-work.button>
                    </div>
                </form>
            </x-work.card>
        @endif
    </div>
</x-app-layout>
