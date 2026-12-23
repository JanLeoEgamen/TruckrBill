<x-app-layout>
    @php
        $type = __(\App\Models\Incident::TYPES[$incident->type]);
        $when = fn (string $date) => \Illuminate\Support\Carbon::parse($date)->format('M j, Y, g:i A');
        $open = $incident->status === 'open';
        $resolved = $incident->status === 'resolved';
        $canResolve = auth()->user()->can('resolve incidents');

        // The one thing this person owes right now (the floating bar at the bottom); null = nobody's turn for them.
        $step = match (true) {
            $canDecide => 'approve',
            $canContest => 'contest',
            $canValidate => 'validate',
            $canCharge && $incident->charged_at === null && (bool) $incidentAccount => 'charge',
            $open && $canResolve && $validated => 'resolve',
            default => null,
        };
        $barTitle = match ($step) {
            'approve' => __('Your approval is needed.'),
            'contest' => __('You can contest this report.'),
            'validate' => __('Your validation is needed.'),
            'charge' => __('Enter the charge for this report.'),
            'resolve' => __('When it is dealt with, write what was done.'),
            default => '',
        };

        // What the top card says about it, in the order someone asks.
        $details = array_filter([
            __('Happened') => $when($incident->happened_at),
            __('Place') => $incident->location,
            __('Store') => $incident->store_name,
            __('Reported by') => (trim((string) $incident->reporter_name) ?: '—') . ' · ' . $when($incident->created_at),
        ]);
    @endphp

    <x-slot name="header">
        <x-page-header title="{{ $type }}">
            <x-work.button variant="secondary" :href="route('incidents.index')">{{ __('Back to incidents') }}</x-work.button>
        </x-page-header>
    </x-slot>

    <div class="container mx-auto max-w-7xl space-y-4 px-4 py-6 sm:px-6 lg:px-8">
        <x-work.errors />

        {{-- The same shape as a bill: the facts at the left, what to do and the money at the right. --}}
        <div class="grid grid-cols-1 items-start gap-4 lg:grid-cols-3">
            <div class="space-y-4 lg:col-span-2">
                <x-work.card>
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="text-xl font-semibold text-gray-900 dark:text-white">{{ $incident->plate_number }}</p>
                            <p class="text-sm text-gray-500 dark:text-gray-400">{{ $incident->company_name }}</p>
                        </div>
                        <x-work.status :status="$incident->status" :label="\App\Models\Incident::STATUSES[$incident->status]" />
                    </div>

                    <dl class="mt-4 grid grid-cols-1 gap-4 border-t border-gray-100 pt-4 sm:grid-cols-2 dark:border-gray-700">
                        @foreach ($details as $label => $value)
                            <div class="min-w-0">
                                <dt class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">{{ $label }}</dt>
                                <dd class="mt-0.5 break-words text-sm text-gray-900 dark:text-white">{{ $value }}</dd>
                            </div>
                        @endforeach
                    </dl>

                    <div class="mt-4 rounded-2xl bg-gray-50 p-4 dark:bg-gray-700/50">
                        <p class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">{{ __('What happened') }}</p>
                        <p class="mt-1 whitespace-pre-line break-words text-gray-900 dark:text-white">{{ $incident->description }}</p>
                    </div>

                    @if ($canOpenTrip)
                        <div class="mt-4">
                            <x-work.button variant="secondary" :href="route('trips.show', $incident->trip_id)">{{ __('Open the trip') }}</x-work.button>
                        </div>
                    @endif
                </x-work.card>

                @if ($photos)
                    <x-work.card :title="__('Photos') . ' (' . count($photos) . ')'">
                        <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">
                            @foreach ($photos as $i => $path)
                                <x-work.file-preview :name="'incident-photo-' . $i" :url="route('incidents.photo', [$incident->id, $i])"
                                    height="h-36" fit="object-cover" :title="__('Photo') . ' ' . ($i + 1)" />
                            @endforeach
                        </div>
                    </x-work.card>
                @endif

                @if ($resolved)
                    <x-work.card :title="__('What was done')">
                        <p class="whitespace-pre-line break-words text-gray-900 dark:text-white">{{ $incident->resolution }}</p>
                        <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">{{ trim((string) $incident->resolver_name) ?: '—' }} · {{ $when($incident->resolved_at) }}</p>
                        @if ($canResolve)
                            <form method="POST" action="{{ route('incidents.reopen', $incident->id) }}" class="mt-4"
                                  data-confirm="{{ __('The note of what was done is cleared.') }}" data-confirm-title="{{ __('Open it again?') }}" data-confirm-yes="{{ __('Open again') }}">
                                @csrf
                                <x-work.button variant="secondary">{{ __('Open again') }}</x-work.button>
                            </form>
                        @endif
                    </x-work.card>
                @endif
            </div>

            <div class="space-y-4">
                @if ($open && ! $canResolve && ! $canContest)
                    <x-work.hint :title="__('What happens next.')">{{ __('Logistics follows it up and writes what was done.') }}</x-work.hint>
                @endif

                {{-- 1. The depot head approves the REPORT (not the depot that filed it). --}}
                @if ($incident->status === 'pending')
                    <x-work.card :title="__('Approval')">
                        @if ($canDecide)
                            <x-work.hint :title="__('Your approval is needed.')" turn>{{ __('Approving tells the company, which can then contest the report for :days days. Logistics validates it after that.', ['days' => \App\Models\Setting::incidentContestDays()]) }}</x-work.hint>
                        @else
                            <x-work.hint :title="__('Waiting for approval.')">{{ $filedByMe ? __('You filed this report, so someone else has to approve it. The company is not told until then.') : __('The depot head approves it first. The company is not told until then.') }}</x-work.hint>
                        @endif
                    </x-work.card>
                @elseif ($incident->status === 'rejected')
                    <x-work.card :title="__('Turned down')">
                        <p class="whitespace-pre-line break-words text-sm text-gray-900 dark:text-white">{{ $incident->reject_reason }}</p>
                        <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">{{ $when($incident->approved_at) }}</p>
                    </x-work.card>
                @elseif ($incident->status === 'withdrawn')
                    <x-work.card :title="__('Withdrawn')">
                        <p class="whitespace-pre-line break-words text-sm text-gray-900 dark:text-white">{{ $incident->validation_note }}</p>
                        <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">{{ trim((string) $incident->validator_name) ?: '—' }} · {{ $when($incident->validated_at) }}</p>
                    </x-work.card>
                @endif

                {{-- 2. The company's turn: once, while the time to contest runs. --}}
                @if ($canContest)
                    <x-work.card :title="__('Contest this report')">
                        <x-work.hint :title="__('You can contest this report.')" turn>{{ __('Until :date. No bill takes its charges while a contest is open. It can be sent once, and Logistics decides when it validates the report.', ['date' => $when($incident->contest_until)]) }}</x-work.hint>
                    </x-work.card>
                @endif

                @if ($contest)
                    <x-work.card :title="__('Contest')">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <x-work.status :status="$contest->status === 'open' ? 'contested' : $contest->status" :label="\App\Models\IncidentContest::STATUSES[$contest->status]" />
                            <p class="text-xs text-gray-500 dark:text-gray-400">{{ trim((string) $contest->filer_name) ?: '—' }} · {{ $when($contest->created_at) }}</p>
                        </div>
                        <p class="mt-3 whitespace-pre-line break-words text-sm text-gray-900 dark:text-white">{{ $contest->reason }}</p>

                        @if ($contestPhotos)
                            <div class="mt-3 grid grid-cols-2 gap-2">
                                @foreach ($contestPhotos as $i => $path)
                                    <x-work.file-preview :name="'contest-photo-' . $i" :url="route('incidents.contest.photo', [$incident->id, $i])"
                                        height="h-28" fit="object-cover" :title="__('Contest photo') . ' ' . ($i + 1)" />
                                @endforeach
                            </div>
                        @endif

                        @if ($contest->status !== 'open')
                            <div class="mt-3 rounded-2xl bg-gray-50 p-3 dark:bg-gray-700/50">
                                <p class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">{{ __('Decision') }}</p>
                                <p class="mt-1 whitespace-pre-line break-words text-sm text-gray-900 dark:text-white">{{ $contest->decision_note }}</p>
                                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ trim((string) $contest->decider_name) ?: '—' }} · {{ $when($contest->decided_at) }}</p>
                            </div>
                        @endif
                    </x-work.card>
                @endif

                {{-- 3. Logistics validates the report, weighing the depot's report and the company's contest. --}}
                @if ($approved)
                    <x-work.card :title="__('Report validation')">
                        @if ($files || $canAttach)
                            <div class="mb-3">
                                <p class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">{{ __('Attached files') }}</p>
                                @if ($files)
                                    <div class="mt-2 flex flex-wrap items-center gap-2">
                                        @foreach ($files as $i => $file)
                                            <x-work.file-chip :url="route('incidents.files.show', [$incident->id, $i])" :path="$file['path']" :name="$file['name']" />
                                        @endforeach
                                    </div>
                                @else
                                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ __('None yet.') }}</p>
                                @endif
                                @if ($canAttach)
                                    <x-work.dialog name="attach-incident-files" variant="secondary" class="mt-3 w-full" :title="__('Attach files')" :submit="__('Attach')" :upload="true"
                                                   :action="route('incidents.files.store', $incident->id)"
                                                   :intro="__('Photos or PDFs that back up the decision. Everyone who can see this report can open them.')">
                                        <x-work.dropzone name="files" multiple :max="\App\Models\Incident::FILES_MAX - count($files)" accept="image/jpeg,image/png,image/webp,application/pdf"
                                                         :label="__('Files')" :hint="__('Press, or drop photos or PDFs here. Up to :max.', ['max' => \App\Models\Incident::FILES_MAX - count($files)])" />
                                    </x-work.dialog>
                                @endif
                            </div>
                        @endif                        @if ($validated)
                            <x-work.hint :title="__('Validated.')">{{ trim((string) $incident->validator_name) ?: '—' }} · {{ $when($incident->validated_at) }}{{ $incident->validation_note ? ': ' . $incident->validation_note : '' }}</x-work.hint>
                        @elseif ($canValidate)
                            <x-work.hint :title="__('Your validation is needed.')" turn>{{ $contest?->status === 'open'
                                ? __('The company contested this report. Validate it to deny the contest, or withdraw it to accept the contest. This is final.')
                                : __('The company did not contest it. Validate it, or withdraw it if it does not stand. This is final.') }}</x-work.hint>
                        @elseif ($contest?->status === 'open')
                            <x-work.hint :title="__('Waiting for Logistics.')">{{ __('The company contested this report. Logistics weighs it with the depot\'s report and validates or withdraws it.') }}</x-work.hint>
                        @elseif ($incident->contest_until !== null && $incident->contest_until > now()->toDateTimeString())
                            <x-work.hint :title="__('The company can contest it.')">{{ __('Until :date. Logistics validates the report after that, or as soon as it is contested.', ['date' => $when($incident->contest_until)]) }}</x-work.hint>
                        @else
                            <x-work.hint :title="__('Waiting for Logistics.')">{{ $filedByMe ? __('You filed this report, so someone else has to validate it.') : __('Logistics validates the report.') }}</x-work.hint>
                        @endif
                    </x-work.card>
                @endif

                {{-- 4. A manager adds the bill charges of a validated report. --}}
                @if ($seesCharges && $validated && ($charges->isNotEmpty() || $canCharge))
                    @php
                        $onBill = function ($charge) use ($incident) {
                            if ($charge->bill_id) {
                                return ['text' => __('On bill :number', ['number' => $charge->bill_number]), 'url' => route('bills.show', $charge->bill_id)];
                            }

                            return ['text' => match (true) {
                                (int) $incident->trip_trucker_id !== (int) $incident->trucker_id => __('Not billed: the trip was given to another company.'),
                                $incident->trip_status === 'cancelled' => __('Not billed: the trip was cancelled.'),
                                $incident->trip_bill_id !== null => __('It goes on the bill within the hour.'),
                                default => __('Waiting for the trip to be billed.'),
                            }];
                        };
                        $net = round((float) $charges->sum('amount'), 2);
                    @endphp
                    <x-work.card :title="__('Bill charges')">
                        @if (! $incidentAccount && $canCharge)
                            <x-work.hint class="mb-3" :title="__('No GL account yet.')">
                                {{ __('Charges from an incident are booked to one GL account, which an administrator picks in System Configuration, Billing.') }}
                                @if ($canPickAccount)
                                    <a href="{{ route('settings.index') }}" class="font-semibold underline underline-offset-4">{{ __('Pick it now') }}</a>
                                @endif
                            </x-work.hint>
                        @elseif ($incidentAccount && $charges->isEmpty() && $canCharge)
                            <p class="mb-3 text-sm text-gray-500 dark:text-gray-400">
                                {{ __('No charges yet. Add the charge of this report.') }}
                            </p>
                        @endif

                        <x-work.charges :charges="$charges" :store="route('incidents.charges.store', $incident->id)" :note="$onBill" :accounts="null" :add="(bool) $incidentAccount && $canCharge" permission="charge incidents"
                                        :destroy="fn ($charge) => route('incidents.charges.destroy', [$incident->id, $charge->id])"
                                        :intro="__('It goes on the bill of this trip. No VAT or withholding tax is worked out on it.')" />

                        @if ($charges->count() > 1)
                            <div class="mt-3 flex items-baseline justify-between gap-3 border-t border-gray-100 pt-3 text-gray-900 dark:border-gray-700 dark:text-white">
                                <p class="text-sm font-semibold">{{ __('Net charges') }}</p>
                                <p class="text-lg font-bold tabular-nums">{{ ($net < 0 ? '−' : '+') . '₱' . number_format(abs($net), 2) }}</p>
                            </div>
                        @endif
                    </x-work.card>
                @endif            </div>
        </div>

        {{-- The ONE step this person owes, floating at the bottom (<x-work.action-bar>, last in the container; the dialogs are
             drawn after it). Everything else on the page is information. Nothing shows when it is nobody's turn. --}}
        @if ($step)
            <x-work.action-bar :title="$barTitle">
                @if ($step === 'approve')
                    <form method="POST" action="{{ route('incidents.approve', $incident->id) }}" class="contents"
                          data-confirm="{{ __('The company is told and can contest it.') }}" data-confirm-title="{{ __('Approve this report?') }}" data-confirm-yes="{{ __('Approve') }}">
                        @csrf
                        <x-work.button variant="primary" class="w-full">{{ __('Approve report') }}</x-work.button>
                    </form>
                    <x-work.dialog part="trigger" name="reject-incident" variant="danger" class="w-full" :title="__('Turn down')" :action="route('incidents.reject', $incident->id)" />
                @elseif ($step === 'contest')
                    <x-work.dialog part="trigger" name="contest-incident" variant="primary" class="w-full" :title="__('Contest the report')" :action="route('incidents.contest', $incident->id)" />
                @elseif ($step === 'validate')
                    <x-work.dialog part="trigger" name="validate-incident" variant="primary" class="w-full" :title="__('Validate report')" :action="route('incidents.validate', $incident->id)" />
                    <x-work.dialog part="trigger" name="withdraw-incident" variant="danger" class="w-full" :title="__('Withdraw report')" :action="route('incidents.validate', $incident->id)" />
                @elseif ($step === 'charge')
                    <x-work.button type="button" variant="primary" class="w-full" aria-haspopup="dialog" x-on:click="$dispatch('open-modal', 'add-charge')">{{ __('Add charge') }}</x-work.button>
                @elseif ($step === 'resolve')
                    <x-work.dialog part="trigger" name="resolve-incident" variant="primary" class="w-full" :title="__('Mark as resolved')" :action="route('incidents.resolve', $incident->id)" />
                @endif
            </x-work.action-bar>

            @if ($step === 'approve')
                <x-work.dialog part="modal" name="reject-incident" variant="danger" :title="__('Turn down')" :action="route('incidents.reject', $incident->id)"
                               :intro="__('The company is never told. The person who filed it is told why.')">
                    <x-work.field :label="__('Why?')">
                        <textarea name="reason" required maxlength="500" rows="3" class="work-input">{{ old('_dialog') === 'reject-incident' ? old('reason') : '' }}</textarea>
                    </x-work.field>
                </x-work.dialog>
            @elseif ($step === 'contest')
                <x-work.dialog part="modal" name="contest-incident" variant="secondary" :title="__('Contest the report')" :submit="__('Send contest')" :upload="true"
                               :action="route('incidents.contest', $incident->id)"
                               :intro="__('Say why this report should not stand. Photos help. Logistics weighs it with the depot\'s report, and that decision is final.')">
                    <x-work.field :label="__('Why do you contest it?')">
                        <textarea name="reason" required maxlength="1000" rows="4" class="work-input">{{ old('_dialog') === 'contest-incident' ? old('reason') : '' }}</textarea>
                    </x-work.field>
                    <x-work.dropzone name="photos" multiple :required="false" :max="\App\Models\Incident::PHOTOS_MAX" accept="image/jpeg,image/png,image/webp"
                                     :label="__('Photos (optional)')" :hint="__('Press, or drop pictures here. Up to :max.', ['max' => \App\Models\Incident::PHOTOS_MAX])" />
                </x-work.dialog>
            @elseif ($step === 'validate')
                <x-work.dialog part="modal" name="validate-incident" variant="primary" :title="__('Validate report')" :submit="__('Validate')" :upload="true" :action="route('incidents.validate', $incident->id)"
                               :intro="__('The report stands. A manager adds its charges.')">
                    <input type="hidden" name="decision" value="validate">
                    <x-work.field :label="__('Your note (optional)')">
                        <textarea name="note" maxlength="1000" rows="3" class="work-input">{{ old('_dialog') === 'validate-incident' ? old('note') : '' }}</textarea>
                    </x-work.field>
                    <x-work.dropzone name="files" multiple :required="false" :max="\App\Models\Incident::FILES_MAX - count($files)" accept="image/jpeg,image/png,image/webp,application/pdf"
                                         :label="__('Files (optional)')" :hint="__('Press, or drop photos or PDFs here. Up to :max.', ['max' => \App\Models\Incident::FILES_MAX - count($files)])" />
                </x-work.dialog>
                <x-work.dialog part="modal" name="withdraw-incident" variant="danger" :title="__('Withdraw report')" :submit="__('Withdraw')" :upload="true" :action="route('incidents.validate', $incident->id)"
                               :intro="__('The report is dropped and nothing goes on a bill. This is final.')">
                    <input type="hidden" name="decision" value="withdraw">
                    <x-work.field :label="__('Why?')">
                        <textarea name="note" required maxlength="1000" rows="3" class="work-input">{{ old('_dialog') === 'withdraw-incident' ? old('note') : '' }}</textarea>
                    </x-work.field>
                    <x-work.dropzone name="files" multiple :required="false" :max="\App\Models\Incident::FILES_MAX - count($files)" accept="image/jpeg,image/png,image/webp,application/pdf"
                                         :label="__('Files (optional)')" :hint="__('Press, or drop photos or PDFs here. Up to :max.', ['max' => \App\Models\Incident::FILES_MAX - count($files)])" />
                </x-work.dialog>
            @elseif ($step === 'resolve')
                <x-work.dialog part="modal" name="resolve-incident" variant="primary" :title="__('Mark as resolved')" :action="route('incidents.resolve', $incident->id)"
                               :intro="__('The trucker is told, with what you write here.')">
                    {{-- What the report costs, so it is seen when the report is closed. --}}
                    @if ($seesCharges)
                        @php
                            $resolveNet = round((float) $charges->sum('amount'), 2);
                        @endphp
                        <div class="rounded-2xl bg-gray-50 p-3 dark:bg-gray-700/50">
                            <p class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">{{ __('Bill charges') }}</p>
                            @if ($charges->isEmpty())
                                <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">{{ __('No bill charges on this report.') }}</p>
                            @else
                                <ul class="mt-2 space-y-1 text-sm text-gray-700 dark:text-gray-200">
                                    @foreach ($charges as $charge)
                                        <li class="flex items-baseline justify-between gap-3">
                                            <span class="min-w-0 break-words">{{ $charge->description }}@if ($charge->remarks)<span class="block text-xs text-gray-500 dark:text-gray-400">{{ $charge->remarks }}</span>@endif</span>
                                            <span class="shrink-0 tabular-nums {{ (float) $charge->amount < 0 ? 'text-red-600 dark:text-red-400' : '' }}">{{ ((float) $charge->amount < 0 ? '−' : '+') . '₱' . number_format(abs((float) $charge->amount), 2) }}</span>
                                        </li>
                                    @endforeach
                                </ul>
                                @if ($charges->count() > 1)
                                    <p class="mt-2 flex items-baseline justify-between gap-3 border-t border-gray-200 pt-2 text-sm font-semibold text-gray-900 dark:border-gray-600 dark:text-white">
                                        <span>{{ __('Net charges') }}</span>
                                        <span class="tabular-nums">{{ ($resolveNet < 0 ? '−' : '+') . '₱' . number_format(abs($resolveNet), 2) }}</span>
                                    </p>
                                @endif
                            @endif
                        </div>
                    @endif
                    <x-work.field :label="__('What was done?')">
                        <textarea name="resolution" required maxlength="1000" rows="4" class="work-input">{{ old('_dialog') === 'resolve-incident' ? old('resolution') : '' }}</textarea>
                    </x-work.field>
                </x-work.dialog>
            @endif
        @endif
    </div>
</x-app-layout>
