@props([
    'charges',          // rows of bill_charges
    'store',            // where "Add charge" posts
    'accounts' => null, // id => label, the GL accounts to pick from; null = the charge is booked to a fixed account (an incident's)
    'selected' => null, // the account "Add charge" starts with
    'destroy',          // fn (charge) => where its x posts
    'note' => null,     // fn (charge) => ['text' => ..., 'url' => ...] under a charge's name, or null
    'intro' => null,    // what adding one does, shown in the dialog
    'add' => true,      // false = no "Add charge" button (an incident with no GL account to book to yet)
    'permission' => 'adjust bills', // who can add and remove a charge (an incident's are a manager's)
    'locked' => null,   // fn (charge) => true: a charge that cannot be removed here (an approved billing adjustment)
])

{{-- The charges of a bill, or of an incident report: the same list and the same "Add charge". --}}
@if ($charges->isNotEmpty())
    <ul class="mb-2 space-y-1 text-sm text-gray-600 dark:text-gray-300">
        @foreach ($charges as $charge)
            @php
                $deducted = (float) $charge->amount < 0;
                $under = $note ? $note($charge) : null;
            @endphp
            <li class="flex min-h-9 items-center justify-between gap-3">
                {{-- The x sits by the name, so every amount of the card ends on one line. --}}
                <div class="flex min-w-0 items-center gap-1">
                    <div class="min-w-0 break-words">
                        <p>{{ $charge->description }}</p>
                        @if ($charge->remarks)
                            <p class="text-xs text-gray-500 dark:text-gray-400">{{ $charge->remarks }}</p>
                        @endif
                        @if ($under)
                            <p class="text-xs text-gray-500 dark:text-gray-400">
                                @if ($under['url'] ?? null)
                                    <a href="{{ $under['url'] }}" class="underline decoration-indigo-300 underline-offset-4 hover:text-indigo-700 dark:hover:text-indigo-300">{{ $under['text'] }}</a>
                                @else
                                    {{ $under['text'] }}
                                @endif
                            </p>
                        @endif
                    </div>
                    @if (! ($locked && $locked($charge)))
                    @can($permission)
                        <form method="POST" action="{{ $destroy($charge) }}" class="shrink-0"
                              data-confirm="{{ __(':name is taken off.', ['name' => $charge->description]) }}"
                              data-confirm-title="{{ __('Remove this charge?') }}" data-confirm-yes="{{ __('Remove') }}" data-confirm-danger>
                            @csrf
                            @method('DELETE')
                            <button type="submit" aria-label="{{ __('Remove charge :name', ['name' => $charge->description]) }}" title="{{ __('Remove') }}"
                                    class="inline-flex h-9 w-9 items-center justify-center rounded-full text-gray-400 transition hover:bg-red-50 hover:text-red-600 focus:outline-none focus:ring-4 focus:ring-red-200 dark:hover:bg-red-900/30 dark:hover:text-red-400">
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 6L6 18M6 6l12 12" /></svg>
                            </button>
                        </form>
                    @endcan
                    @endif
                </div>
                <span class="shrink-0 tabular-nums {{ $deducted ? 'text-red-600 dark:text-red-400' : '' }}">{{ ($deducted ? '−' : '+') . '₱' . number_format(abs((float) $charge->amount), 2) }}</span>
            </li>
        @endforeach
    </ul>
@endif

@if ($add)
@can($permission)
    <x-work.dialog name="add-charge" :title="__('Add charge')" :intro="$intro" :action="$store" class="w-full border-dashed">
        <x-slot name="trigger">
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 5v14M5 12h14" /></svg>
            {{ __('Add charge') }}
        </x-slot>
        @if ($accounts !== null)
        <x-work.field :label="__('What is it for?')">
            <select name="gl_account_id" required class="work-input">
                <option value="">{{ __('Choose...') }}</option>
                @foreach ($accounts as $id => $label)
                    <option value="{{ $id }}" @selected((string) old('gl_account_id', $selected) === (string) $id)>{{ $label }}</option>
                @endforeach
            </select>
        </x-work.field>
        @if (! $accounts)
            <p class="text-sm text-amber-800 dark:text-amber-200">{{ __('No GL accounts yet. Add them under Master Data, GL accounts.') }}</p>
        @endif
        @can('edit masterlists')
            <p class="text-xs"><a href="{{ route('gl-accounts.index') }}" class="font-semibold text-indigo-700 underline underline-offset-4 dark:text-indigo-300">{{ __('Edit the list of GL accounts') }}</a></p>
        @endcan
        @endif
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <x-work.field :label="__('Type')">
                <select name="kind" required class="work-input">
                    <option value="add">{{ __('Add to the total') }}</option>
                    <option value="deduct" @selected(old('kind') === 'deduct')>{{ __('Deduct from the total') }}</option>
                </select>
            </x-work.field>
            <x-work.field :label="__('Amount (₱)')">
                <input type="number" name="amount" required step="0.01" min="0.01" max="99999999" inputmode="decimal" value="{{ old('amount') }}" placeholder="0.00" class="work-input">
            </x-work.field>
        </div>
        <x-work.field :label="__('Remarks (optional)')">
            <textarea name="remarks" maxlength="255" rows="2" class="work-input">{{ old('_dialog') === 'add-charge' ? old('remarks') : '' }}</textarea>
        </x-work.field>
    </x-work.dialog>
@endcan
@endif
