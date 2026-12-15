{{-- The incidents of one trip, and the button that reports one. On the trip's page. --}}
@php
    $canReport = auth()->user()->can('report incidents') && in_array($trip->status, \App\Models\Incident::TRIP_STATUSES, true);
    $reopened = old('_dialog') === 'report-incident';
@endphp

@if ($canReport || $incidents->isNotEmpty())
    <x-work.card :title="__('Incidents') . ' (' . $incidents->count() . ')'">
        @if ($incidents->isNotEmpty())
            <ul class="mb-3 divide-y divide-gray-100 dark:divide-gray-700">
                @foreach ($incidents as $incident)
                    <li class="flex flex-wrap items-center justify-between gap-3 py-3">
                        <div class="min-w-0">
                            <a href="{{ route('incidents.show', $incident->id) }}" class="font-medium text-gray-900 underline decoration-indigo-300 underline-offset-4 hover:text-indigo-700 dark:text-white dark:hover:text-indigo-300">{{ __(\App\Models\Incident::TYPES[$incident->type]) }}</a>
                            <p class="text-sm text-gray-500 dark:text-gray-400">{{ \Illuminate\Support\Carbon::parse($incident->happened_at)->format('M j, g:i A') }}{{ $incident->store_name ? ' · ' . $incident->store_name : '' }}</p>
                        </div>
                        <x-work.status :status="$incident->status" :label="\App\Models\Incident::STATUSES[$incident->status]" />
                    </li>
                @endforeach
            </ul>
        @endif

        @if ($canReport)
            <x-work.dialog name="report-incident" upload :title="__('Report an incident')" :submit="__('Send report')" :action="route('trips.incidents.store', $trip->id)"
                           :intro="__('For an accident, a breakdown, a delay or damaged goods. Logistics is told at once.')">
                <x-work.field :label="__('What kind of problem?')">
                    <select name="type" required class="work-input pr-10">
                        @foreach (\App\Models\Incident::TYPES as $value => $label)
                            <option value="{{ $value }}" @selected($reopened && old('type') === $value)>{{ __($label) }}</option>
                        @endforeach
                    </select>
                </x-work.field>
                @can('adjust bills')
                    <x-work.field :label="__('GL account (optional)')">
                        <select name="gl_account_id" class="work-input pr-10">
                            <option value="">{{ __('None') }}</option>
                            @foreach ($glAccounts as $id => $label)
                                <option value="{{ $id }}" @selected($reopened && (int) old('gl_account_id') === (int) $id)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </x-work.field>
                @endcan
                <x-work.field :label="__('When did it happen?')">
                    <input type="datetime-local" name="happened_at" required max="{{ now()->format('Y-m-d\TH:i') }}" value="{{ $reopened ? old('happened_at') : now()->format('Y-m-d\TH:i') }}" class="work-input">
                </x-work.field>
                @if ($stops->isNotEmpty())
                    <x-work.field :label="__('Which store? (optional)')">
                        <select name="store_id" class="work-input pr-10">
                            <option value="">{{ __('None') }}</option>
                            @foreach ($stops as $stop)
                                <option value="{{ $stop->store_id }}" @selected($reopened && (int) old('store_id') === (int) $stop->store_id)>{{ $stop->store_name }}</option>
                            @endforeach
                        </select>
                    </x-work.field>
                @endif
                <x-work.field :label="__('Where? (optional)')">
                    <input type="text" name="location" maxlength="200" value="{{ $reopened ? old('location') : '' }}" class="work-input">
                </x-work.field>
                <x-work.field :label="__('What happened?')">
                    <textarea name="description" required maxlength="2000" rows="4" class="work-input">{{ $reopened ? old('description') : '' }}</textarea>
                </x-work.field>
                <x-work.dropzone name="photos" multiple :required="false" :max="\App\Models\Incident::PHOTOS_MAX" accept="image/jpeg,image/png,image/webp"
                                 :label="__('Photos (optional)')" :hint="__('Press, or drop pictures here. Up to :max.', ['max' => \App\Models\Incident::PHOTOS_MAX])" />
            </x-work.dialog>
        @endif
    </x-work.card>
@endif
