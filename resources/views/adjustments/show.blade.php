<x-app-layout>
    @php
        $negative = $adjustment->type === 'negative';
        $sign = $negative ? '−' : '+';
        $money = fn ($amount) => $sign . '₱' . number_format(abs((float) $amount), 2);
        $when = fn ($date) => \Illuminate\Support\Carbon::parse($date)->format('M j, Y, g:i A');
        $who = fn ($name) => trim((string) $name) ?: '—';
        $differs = $adjustment->final_amount !== null && round((float) $adjustment->final_amount, 2) !== round((float) $adjustment->requested_amount, 2);

        // The ONE step this person owes now (the floating bar); null = nobody's turn for them.
        $step = match (true) {
            $canFirst => 'first',
            $canFinal => 'final',
            default => null,
        };
        $barTitle = match ($step) {
            'first' => __('Your review is needed.'),
            'final' => __('Set the final amount.'),
            default => '',
        };
    @endphp

    <x-slot name="header">
        <x-page-header title="{{ __('Billing adjustment') }} #{{ $adjustment->id }}">
            <x-work.button variant="secondary" :href="route('adjustments.index')">{{ __('Back to adjustments') }}</x-work.button>
        </x-page-header>
    </x-slot>

    <div class="container mx-auto max-w-7xl space-y-4 px-4 py-6 sm:px-6 lg:px-8">
        <x-work.errors />

        <div class="grid grid-cols-1 items-start gap-4 lg:grid-cols-3">
            <div class="space-y-4 lg:col-span-2">
                <x-work.card>
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="text-xl font-semibold tabular-nums {{ $negative ? 'text-red-600 dark:text-red-400' : 'text-gray-900 dark:text-white' }}">{{ $money($adjustment->final_amount ?? $adjustment->requested_amount) }}</p>
                            <p class="text-sm text-gray-500 dark:text-gray-400">{{ $adjustment->company_name }} · {{ __(\App\Models\BillingAdjustment::TYPES[$adjustment->type]) }}</p>
                        </div>
                        <x-work.status :status="$adjustment->status" :label="\App\Models\BillingAdjustment::STATUSES[$adjustment->status]" />
                    </div>

                    <dl class="mt-4 grid grid-cols-1 gap-4 border-t border-gray-100 pt-4 sm:grid-cols-2 dark:border-gray-700">
                        <div class="min-w-0">
                            <dt class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">{{ __('About bill') }}</dt>
                            <dd class="mt-0.5 break-words text-sm text-gray-900 dark:text-white">
                                @if ($canOpenBill)
                                    <a href="{{ route('bills.show', $adjustment->bill_id) }}" class="font-semibold underline underline-offset-4">{{ $adjustment->bill_number }}</a>
                                @else
                                    {{ $adjustment->bill_number }}
                                @endif
                                @if ($adjustment->bill_company)
                                    · {{ $adjustment->bill_company }}
                                @endif
                            </dd>
                        </div>
                        @if ($adjustment->trip_id)
                            <div class="min-w-0">
                                <dt class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">{{ __('About trip') }}</dt>
                                <dd class="mt-0.5 break-words text-sm text-gray-900 dark:text-white">{{ substr((string) $adjustment->trip_date, 0, 10) }}</dd>
                            </div>
                        @endif
                        <div class="min-w-0">
                            <dt class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">{{ __('Requested') }}</dt>
                            <dd class="mt-0.5 break-words text-sm tabular-nums text-gray-900 dark:text-white">{{ $money($adjustment->requested_amount) }}</dd>
                        </div>
                        @if ($adjustment->final_amount !== null)
                            <div class="min-w-0">
                                <dt class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">{{ __('Final amount') }}</dt>
                                <dd class="mt-0.5 break-words text-sm font-semibold tabular-nums text-gray-900 dark:text-white">{{ $money($adjustment->final_amount) }}{{ $differs ? ' · ' . __('not what was asked') : '' }}</dd>
                            </div>
                        @endif
                        <div class="min-w-0">
                            <dt class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">{{ __('Asked by') }}</dt>
                            <dd class="mt-0.5 break-words text-sm text-gray-900 dark:text-white">{{ $who($adjustment->requester_name) }} · {{ $when($adjustment->created_at) }}</dd>
                        </div>
                    </dl>

                    <div class="mt-4 rounded-2xl bg-gray-50 p-4 dark:bg-gray-700/50">
                        <p class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">{{ __('Why') }}</p>
                        <p class="mt-1 whitespace-pre-line break-words text-gray-900 dark:text-white">{{ $adjustment->explanation }}</p>
                    </div>
                </x-work.card>
            </div>

            <div class="space-y-4">
                {{-- Where it is in the two approvals, and who said what. --}}
                <x-work.card :title="__('Approvals')">
                    <ol class="space-y-4 text-sm">
                        <li>
                            <p class="font-semibold text-gray-900 dark:text-white">{{ __('Approver 01') }}</p>
                            @if ($adjustment->first_at)
                                <p class="text-gray-700 dark:text-gray-300">{{ $adjustment->rejected_level === 'first' ? __('Turned it down') : __('Sent it on') }} · {{ $who($adjustment->first_name_of) }}</p>
                                <p class="text-xs text-gray-500 dark:text-gray-400">{{ $when($adjustment->first_at) }}</p>
                                @if ($adjustment->first_note)
                                    <p class="mt-1 whitespace-pre-line break-words text-gray-900 dark:text-white">{{ $adjustment->first_note }}</p>
                                @endif
                            @elseif ($canFirst)
                                <x-work.hint :title="__('Your review is needed.')" turn>{{ __('Send it on to Approver 02 if the request stands, or turn it down and say why.') }}</x-work.hint>
                            @else
                                <p class="text-gray-500 dark:text-gray-400">{{ __('Waiting for Approver 01.') }}</p>
                            @endif
                        </li>
                        @if ($adjustment->rejected_level !== 'first')
                            <li>
                                <p class="font-semibold text-gray-900 dark:text-white">{{ __('Approver 02') }}</p>
                                @if ($adjustment->final_at)
                                    <p class="text-gray-700 dark:text-gray-300">{{ $adjustment->rejected_level === 'final' ? __('Turned it down') : __('Approved :amount', ['amount' => $money($adjustment->final_amount)]) }} · {{ $who($adjustment->final_name_of) }}</p>
                                    <p class="text-xs text-gray-500 dark:text-gray-400">{{ $when($adjustment->final_at) }}</p>
                                    @if ($adjustment->final_note)
                                        <p class="mt-1 whitespace-pre-line break-words text-gray-900 dark:text-white">{{ $adjustment->final_note }}</p>
                                    @endif
                                @elseif ($canFinal)
                                    <x-work.hint :title="__('Set the final amount.')" turn>{{ __('You can approve a different amount than the one asked for. The amount you set is the only one that is applied.') }}</x-work.hint>
                                @else
                                    <p class="text-gray-500 dark:text-gray-400">{{ $adjustment->status === 'for_final' ? __('Waiting for Approver 02.') : __('After Approver 01.') }}</p>
                                @endif
                            </li>
                        @endif
                    </ol>
                </x-work.card>

                @if ($canFinal && $account === null)
                    <x-work.hint :title="__('No GL account yet.')">
                        {{ __('Approved adjustments are booked to one GL account, which an administrator picks in System Configuration, Billing. Until then it cannot be approved (it can still be turned down).') }}
                        @if ($canPickAccount)
                            <a href="{{ route('settings.index') }}" class="font-semibold underline underline-offset-4">{{ __('Pick it now') }}</a>
                        @endif
                    </x-work.hint>
                @endif

                @if ($adjustment->status === 'approved')
                    <x-work.card :title="__('On the next bill')">
                        @if ($charge?->bill_id)
                            <x-work.hint :title="__('Applied.')">
                                {{ __('It is on bill') }}
                                @if ($canOpenBill)
                                    <a href="{{ route('bills.show', $charge->bill_id) }}" class="font-semibold underline underline-offset-4">{{ $charge->bill_number }}</a>.
                                @else
                                    {{ $charge->bill_number }}.
                                @endif
                                {{ __('It is never applied again.') }}
                            </x-work.hint>
                        @else
                            <x-work.hint :title="__('Waiting for the next billing run.')">{{ __('The weekly run puts it on the next bill of this trucker, and only once.') }}</x-work.hint>
                        @endif
                    </x-work.card>
                @elseif ($adjustment->status === 'rejected')
                    <x-work.card :title="__('Turned down')">
                        <p class="text-sm text-gray-700 dark:text-gray-300">{{ __('Nothing goes on a bill. A new request can be sent if something has changed.') }}</p>
                    </x-work.card>
                @endif
            </div>
        </div>

        @if ($step)
            <x-work.action-bar :title="$barTitle">
                @if ($step === 'first')
                    <form method="POST" action="{{ route('adjustments.first', $adjustment->id) }}" class="contents"
                          data-confirm="{{ __('It goes to Approver 02, who sets the final amount.') }}" data-confirm-title="{{ __('Send it on?') }}" data-confirm-yes="{{ __('Send on') }}">
                        @csrf
                        <input type="hidden" name="decision" value="approve">
                        <x-work.button variant="primary" class="w-full">{{ __('Send to Approver 02') }}</x-work.button>
                    </form>
                    <x-work.dialog part="trigger" name="reject-adjustment-first" variant="danger" class="w-full" :title="__('Turn down')" :action="route('adjustments.first', $adjustment->id)" />
                @else
                    @if ($account)
                        <x-work.dialog part="trigger" name="approve-adjustment" variant="primary" class="w-full" :title="__('Approve')" :action="route('adjustments.final', $adjustment->id)" />
                    @endif
                    <x-work.dialog part="trigger" name="reject-adjustment-final" variant="danger" class="w-full" :title="__('Turn down')" :action="route('adjustments.final', $adjustment->id)" />
                @endif
            </x-work.action-bar>

            @if ($step === 'first')
                <x-work.dialog part="modal" name="reject-adjustment-first" variant="danger" :title="__('Turn down')" :action="route('adjustments.first', $adjustment->id)"
                               :intro="__('Nothing goes on a bill. The company is told why.')">
                    <input type="hidden" name="decision" value="reject">
                    <x-work.field :label="__('Why?')">
                        <textarea name="note" required maxlength="1000" rows="3" class="work-input">{{ old('_dialog') === 'reject-adjustment-first' ? old('note') : '' }}</textarea>
                    </x-work.field>
                </x-work.dialog>
            @else
                @if ($account)
                <x-work.dialog part="modal" name="approve-adjustment" variant="primary" :title="__('Approve')" :action="route('adjustments.final', $adjustment->id)"
                               :intro="__('The amount you set goes on the next bill of the company, once. The company is told, also when it is not the amount it asked for.')">
                    <input type="hidden" name="decision" value="approve">
                    <x-work.field :label="__('Final amount (₱)')" :hint="__('Asked for :amount. Without a sign: it is :kind.', ['amount' => $money($adjustment->requested_amount), 'kind' => $negative ? __('taken off the bill') : __('added to the bill')])">
                        <input type="number" name="amount" required min="0.01" max="99999999" step="0.01" inputmode="decimal" class="work-input"
                               value="{{ old('_dialog') === 'approve-adjustment' ? old('amount') : number_format((float) $adjustment->requested_amount, 2, '.', '') }}">
                    </x-work.field>
                    <x-work.field :label="__('Your note (optional)')">
                        <textarea name="note" maxlength="1000" rows="3" class="work-input">{{ old('_dialog') === 'approve-adjustment' ? old('note') : '' }}</textarea>
                    </x-work.field>
                </x-work.dialog>
                @endif
                <x-work.dialog part="modal" name="reject-adjustment-final" variant="danger" :title="__('Turn down')" :action="route('adjustments.final', $adjustment->id)"
                               :intro="__('Nothing goes on a bill. The company is told why.')">
                    <input type="hidden" name="decision" value="reject">
                    <x-work.field :label="__('Why?')">
                        <textarea name="note" required maxlength="1000" rows="3" class="work-input">{{ old('_dialog') === 'reject-adjustment-final' ? old('note') : '' }}</textarea>
                    </x-work.field>
                </x-work.dialog>
            @endif
        @endif
    </div>
</x-app-layout>
