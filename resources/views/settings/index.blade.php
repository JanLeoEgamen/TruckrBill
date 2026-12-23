<x-app-layout>
    <x-slot name="header">
        <x-page-header title="{{ __('System Configuration') }}" />
    </x-slot>

    @php
        $input = 'block w-full rounded-xl border border-gray-200 bg-gray-50 px-3.5 py-2.5 text-sm leading-5 text-gray-900 placeholder-gray-400 transition focus:border-gray-900 focus:bg-white focus:outline-none focus:ring-4 focus:ring-gray-200 disabled:cursor-not-allowed disabled:opacity-60 dark:border-gray-600 dark:bg-gray-700/60 dark:text-white dark:placeholder-gray-400 dark:focus:border-gray-300 dark:focus:bg-gray-700 dark:focus:ring-gray-600 dark:[color-scheme:dark]';
        $submitButton = 'rounded-full bg-indigo-600 px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-indigo-700 focus:outline-none focus:ring-4 focus:ring-gray-300 disabled:opacity-60 dark:focus:ring-gray-600';
        $canEdit = auth()->user()->can('edit settings');

        // The tabs, in the order they are drawn. The first one is open until settings.js reads the URL hash.
        $tabs = [
            'branding' => [__('Branding'), __('Name, logo and colours')],
            'billing' => [__('Billing'), __('Bills, incidents, old trips, pay')],
            'maps' => [__('Maps'), __('Maps, live position, roads')],
            'notifications' => [__('Notifications'), __('Email, who is told')],
            'public-pages' => [__('Public pages'), __('Support, privacy, terms')],
        ];
    @endphp

    <div class="container mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8">
        {{--
            One form for the whole page. The settings are grouped into tabs (resources/js/pages/settings.js shows
            one panel at a time and keeps the URL hash), but every panel stays in the form, so Save sends them all.
            Saving is confirmed (the page's shared confirmation modal) and sent by settings.js. A new setting goes
            into the panel it belongs to as an <x-settings.field>.
        --}}
        {{-- novalidate: the browser cannot point at a field inside a hidden tab, and then refuses the submit without a word.
             settings.js checks the fields itself on submit, opens the tab of the first wrong one, and the server validates anyway. --}}
        <form id="settings-form" method="POST" action="{{ route('settings.update') }}" enctype="multipart/form-data" novalidate
              data-confirm-title="{{ __('Confirm Save') }}"
              data-confirm-message="{{ __('Are you sure you want to save the system configuration? The app name and logo change on every page, and the public privacy policy and terms of service pages change.') }}"
              data-confirm-label="{{ __('Save Configuration') }}"
              data-label-edited="{{ __('Edited') }}"
              data-label-was="{{ __('Was') }}"
              data-label-undo="{{ __('Undo') }}"
              data-label-on="{{ __('On') }}"
              data-label-off="{{ __('Off') }}"
              data-label-none="{{ __('No unsaved changes') }}"
              data-label-change="{{ __('1 unsaved change') }}"
              data-label-changes="{{ __(':n unsaved changes') }}"
              data-label-needs="{{ __('Has no effect while ":name" is off.') }}"
              data-label-jump="{{ __('Jump to') }}">
            @csrf
            @method('PUT')

            <div class="lg:grid lg:grid-cols-[14rem_minmax(0,1fr)] lg:items-start lg:gap-8">
                <div class="lg:sticky lg:top-24">
                {{-- Finds a setting on any tab (settings.js). No id and no name: it is not a setting, and the unsaved changes guard skips a search box. --}}
                <div class="relative mb-3">
                    <svg class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7" /><path d="m20 20-3.5-3.5" /></svg>
                    <input type="search" data-settings-search autocomplete="off" spellcheck="false"
                           placeholder="{{ __('Find a setting...') }}" aria-label="{{ __('Find a setting') }}"
                           class="block h-10 w-full rounded-full border border-indigo-300 bg-white pl-10 pr-4 text-sm text-gray-900 shadow-sm placeholder:text-gray-400 focus:border-indigo-500 focus:ring-indigo-500 dark:border-gray-600 dark:bg-gray-800 dark:text-white">
                </div>

                {{-- The tabs: a scrolling strip on a phone, a column beside the settings from lg. --}}
                <nav id="settings-tabs" role="tablist" aria-label="{{ __('System Configuration') }}"
                     class="relative -mx-4 mb-5 flex gap-1.5 overflow-x-auto px-4 pb-1 sm:-mx-6 sm:px-6 lg:mx-0 lg:mb-0 lg:flex-col lg:gap-1 lg:overflow-visible lg:px-0 lg:pb-0">
                    @foreach ($tabs as $id => [$title, $subtitle])
                        <button type="button" role="tab" id="settings-tab-{{ $id }}" data-settings-tab="{{ $id }}"
                                aria-controls="settings-panel-{{ $id }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}"
                                tabindex="{{ $loop->first ? '0' : '-1' }}"
                                class="group flex shrink-0 items-center gap-2 rounded-xl px-3.5 py-2 text-left text-sm font-medium text-gray-600 transition hover:bg-gray-100 hover:text-gray-900 focus:outline-none focus-visible:ring-4 focus-visible:ring-gray-300 aria-selected:bg-accent aria-selected:text-accent-on aria-selected:hover:bg-accent lg:px-4 lg:py-2.5 dark:text-gray-300 dark:hover:bg-gray-800 dark:hover:text-white dark:focus-visible:ring-gray-600 ">
                            <span class="min-w-0">
                                <span class="block whitespace-nowrap lg:whitespace-normal">{{ $title }}</span>
                                <span class="hidden text-xs font-normal text-gray-500 lg:block dark:text-gray-400">{{ $subtitle }}</span>
                            </span>
                            {{-- How many fields of this tab differ from what is saved (filled in by settings.js). --}}
                            <span data-tab-count class="ml-auto hidden min-w-5 rounded-full bg-accent px-1.5 text-center text-[11px] font-semibold leading-5 text-accent-on" aria-hidden="true"></span>
                        </button>
                    @endforeach
                </nav>
                </div>

                <div class="min-w-0">
                    {{-- Shown by settings.js while the search finds nothing. --}}
                    <p data-settings-empty hidden class="rounded-2xl border border-dashed border-gray-300 px-5 py-10 text-center text-sm text-gray-500 dark:border-gray-600 dark:text-gray-400 [&:not([hidden])]:block">{{ __('No setting matches that. Try another word.') }}</p>

                    {{-- The name and logo every page, error page and email shows (Setting::brand()). --}}
                    <x-settings.panel id="branding" :title="__('Branding')" active
                        :description="__('The name and logo shown in the menu, on the sign in pages, in the browser tab and in emails, and the colour theme of the whole app.')">
                        <x-settings.section>
                            <x-settings.field :label="__('App name')" for="app-name">
                                <input type="text" name="app_name" id="app-name" required maxlength="60"
                                       value="{{ $brand['name'] }}" placeholder="{{ \App\Models\Setting::DEFAULT_APP_NAME }}" @disabled(! $canEdit)
                                       class="{{ $input }}">
                            </x-settings.field>

                            <x-settings.field :label="__('Logo')" for="app-logo"
                                :hint="__('JPG, PNG or WebP, up to 2 MB.')"
                                :detail="__('A square picture with a transparent background works best: it is shown small, in the menu and on light and dark panels.')">
                                <div class="flex flex-wrap items-center gap-4">
                                    {{-- What the logo looks like now; settings.js swaps in the picked file. A picture
                                         on the sign in panel and the menu sits on light AND dark backgrounds. --}}
                                    <div id="app-logo-preview"
                                         class="flex h-16 w-16 flex-shrink-0 items-center justify-center rounded-xl border border-gray-200 bg-gray-50 p-2 text-gray-900 dark:border-gray-600 dark:bg-gray-700/60 dark:text-white">
                                        <x-application-logo class="h-full w-full fill-current" />
                                    </div>

                                    <div class="min-w-0 flex-1">
                                        <input type="file" name="app_logo" id="app-logo" accept="image/png,image/jpeg,image/webp" @disabled(! $canEdit)
                                               class="block w-full text-sm text-gray-600 file:mr-3 file:cursor-pointer file:rounded-full file:border-0 file:bg-accent file:px-4 file:py-2 file:text-sm file:font-semibold file:text-accent-on hover:file:bg-accent-hover disabled:opacity-60 dark:text-gray-300 ">

                                        @if ($brand['logo'])
                                            <label for="remove-app-logo" class="mt-3 inline-flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
                                                <input type="checkbox" name="remove_app_logo" id="remove-app-logo" value="1" @disabled(! $canEdit)
                                                       class="rounded border-gray-300 text-gray-900 focus:ring-gray-400 dark:border-gray-600 dark:bg-gray-700">
                                                {{ __('Remove the logo and use the built-in one') }}
                                            </label>
                                        @endif
                                    </div>
                                </div>
                            </x-settings.field>
                        </x-settings.section>

                        {{-- The colour of the whole app (App\Support\Theme, config/themes.php). Picking one previews it on
                             this page at once (settings.js); it is only saved with the rest of the form. --}}
                        <x-settings.section :title="__('Colour theme')"
                            :description="__('The colour of buttons, links and highlights on every page.')"
                            :detail="__('It also colours the page you are on in the menu, in light and dark mode. Pick one to see it here before you save.')">
                            <x-settings.field :label="__('Theme')" for="theme-accent" stacked>
                                {{-- The swatches ARE the picker. The dropdown below is the real form field (settings.js tracks it for
                                     Edited / Undo and posts it) but is hidden: two controls for one choice was clutter. --}}
                                <div class="space-y-4" role="group" aria-label="{{ __('Colour theme') }}"
                                     data-theme-swatches data-themes='@json($themePreviews)'>
                                    {{-- Two rows: plain colours, then gradients (a theme with a `gradient` in config/themes.php). --}}
                                    @foreach ([false => __('Colours'), true => __('Gradients')] as $isGradient => $groupTitle)
                                        <div>
                                            <p class="mb-2 text-xs font-medium uppercase tracking-wide text-gray-500 dark:text-gray-400">{{ $groupTitle }}</p>
                                            <div class="flex flex-wrap items-center gap-x-2.5 gap-y-3">
                                                @foreach ($themes as $slug => $label)
                                                    @continue($swatches[$slug]['gradient'] !== (bool) $isGradient)
                                                    <button type="button" data-theme-swatch="{{ $slug }}" title="{{ $label }}" @disabled(! $canEdit)
                                                aria-label="{{ $label }}" aria-pressed="{{ $slug === $themeAccent ? 'true' : 'false' }}"
                                                class="group relative h-8 w-8 rounded-full border-2 border-white shadow-sm ring-1 ring-gray-300 transition hover:scale-110 focus:outline-none focus-visible:ring-4 focus-visible:ring-gray-400 disabled:cursor-not-allowed disabled:opacity-60 aria-pressed:ring-2 aria-pressed:ring-gray-900 dark:border-gray-800 dark:ring-gray-600 dark:aria-pressed:ring-white"
                                                style="background: {{ $swatches[$slug]['paint'] }}">
                                            <svg class="absolute inset-0 m-auto hidden h-4 w-4 text-white group-aria-pressed:block" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M16.7 5.3a1 1 0 0 1 0 1.4l-7.5 7.5a1 1 0 0 1-1.4 0L3.3 9.7a1 1 0 1 1 1.4-1.4l3.8 3.8 6.8-6.8a1 1 0 0 1 1.4 0Z" clip-rule="evenodd" /></svg>
                                        </button>
                                                @endforeach
                                            </div>
                                        </div>
                                    @endforeach
                                </div>

                                {{-- The name of the picked theme, kept up to date by settings.js. --}}
                                <p data-theme-name class="mt-3 text-sm font-medium text-gray-700 dark:text-gray-200">{{ $themes[$themeAccent] ?? '' }}{{ $themeAccent === $themeDefault ? ' (' . __('default') . ')' : '' }}</p>

                                <select name="theme_accent" id="theme-accent" @disabled(! $canEdit) tabindex="-1" aria-hidden="true" class="sr-only" data-select-menu="off">
                                    @foreach ($themes as $slug => $label)
                                        <option value="{{ $slug }}" @selected($slug === $themeAccent)>{{ __($label) }}{{ $slug === $themeDefault ? ' (' . __('default') . ')' : '' }}</option>
                                    @endforeach
                                </select>
                            </x-settings.field>
                        </x-settings.section>
                    </x-settings.panel>

                    {{--
                        Who receives a copy of EVERY notification. People always get the ones about
                        themselves; the users picked here also get everyone's, plus staff-only ones
                        (someone signed up). A module adds its own notification card here.
                    --}}
                    <x-settings.panel id="notifications" :title="__('Notifications')" cards
                        :description="__('People are always told about what concerns them, in the bell. Here: what else is sent, and who else is told.')">
                      <x-settings.card :title="__('Notifications')"
                          :description="__('How they are delivered, and who also gets everyone\'s.')">
                        <x-settings.section :title="__('Copies')" :description="__('Both need a running queue worker.')">
                            <x-settings.field :label="__('Send notifications by email')" for="email-notifications" switch
                                :hint="__('Also email each notification to its recipient.')"
                                :detail="__('Everyone who gets a notification also gets it by email, at the address of their account. Needs the mail settings of the server and a running queue worker.')">
                                <x-slot:note>
                                    @if ($emailNotifications && in_array($mailer, ['log', 'array'], true))
                                        <p class="mt-2 text-xs font-medium text-red-700 dark:text-red-300">
                                            {{ __('The server mailer is ":mailer": emails are only written to the log, not delivered.', ['mailer' => $mailer]) }}
                                        </p>
                                    @endif
                                </x-slot:note>
                                <x-settings.switch name="email_notifications" id="email-notifications" :checked="$emailNotifications" :disabled="! $canEdit" />
                            </x-settings.field>
                        </x-settings.section>

                        <x-settings.section :title="__('Also notify')"
                            :description="__('Pick the users who should also receive every notification of every person.')">
                            <x-settings.field :label="__('Users')" for="notification-watchers" stacked
                                :hint="__('They get a copy of every notification.')"
                                :detail="__('They see them under Notifications in the menu. Whoever causes an event is not told about their own action.')">
                                {{-- An empty entry is always sent, so un-picking everybody is saved as "nobody". --}}
                                <input type="hidden" name="notification_watchers[]" value="">
                                <select multiple name="notification_watchers[]" id="notification-watchers" @disabled(! $canEdit)
                                        data-placeholder="{{ __('Nobody') }}" data-count-label="{{ __('{n} users') }}"
                                        class="{{ $input }}">
                                    @foreach ($users as $user)
                                        <option value="{{ $user->id }}" @selected(in_array((int) $user->id, $watchers, true))>
                                            {{ $user->name }} · {{ $user->email }}
                                        </option>
                                    @endforeach
                                </select>
                            </x-settings.field>
                        </x-settings.section>
                      </x-settings.card>

                      {{-- A module with its own notifications adds a card here, beside the one above. --}}
                    </x-settings.panel>

                    {{-- When bills are made and which trips they take (App\Models\Bill). The tax rates are the tax codes. --}}
                    <x-settings.panel id="billing" :title="__('Billing')"
                        :description="__('Used when a bill is made. Bills that already exist do not change.')">
                        <x-settings.section :title="__('Weekly billing')"
                            :description="__('Bills are made automatically once a week, at 6:00 AM, for the closed trips delivered on the days below.')">
                            @foreach ([
                                ['bill_run_day', 'bill-run-day', __('Make the bills every'), __('The day the bills are made.'), $billing['run_day']],
                                ['bill_from_day', 'bill-from-day', __('Bill trips delivered from'), __('The first delivery day, in the days before the bills are made.'), $billing['from_day']],
                                ['bill_to_day', 'bill-to-day', __('Up to'), __('The last delivery day.'), $billing['to_day']],
                            ] as [$name, $id, $label, $hint, $chosen])
                                <x-settings.field :label="$label" :for="$id" :hint="$hint">
                                    <select name="{{ $name }}" id="{{ $id }}" @disabled(! $canEdit) class="{{ $input }} pr-10">
                                        @foreach (\App\Models\Setting::WEEKDAYS as $number => $weekday)
                                            <option value="{{ $number }}" @selected($number === $chosen)>{{ __($weekday) }}</option>
                                        @endforeach
                                    </select>
                                </x-settings.field>
                            @endforeach

                            <x-settings.field :label="__('Also bill older trips')" for="bill-include-older" switch
                                :hint="__('Include earlier trips that were never billed, such as Monday to Wednesday deliveries.')"
                                :detail="__('Off: only trips delivered on the days above are billed. Others wait until someone bills them on the Bills page. On: every closed trip that was never billed is included, up to the last day.')">
                                <x-settings.switch name="bill_include_older" id="bill-include-older" :checked="$billing['include_older']" :disabled="! $canEdit" />
                            </x-settings.field>
                        </x-settings.section>

                        <x-settings.section :title="__('Incident reports')"
                            :description="__('The depot head approves an incident report before the company hears of it. After that the company has this long to contest it, then Logistics validates it and a manager adds its charges.')">
                            <x-settings.field :label="__('Time to contest')" for="incident-contest-days" :unit="__('days')"
                                :hint="__('How long the company has to contest an approved report before Logistics can validate it. 0 means no wait.')">
                                <input type="number" name="incident_contest_days" id="incident-contest-days" min="0" max="30" step="1" required value="{{ $billing['contest_days'] }}" @disabled(! $canEdit) class="{{ $input }}">
                            </x-settings.field>
                            <x-settings.field :label="__('GL account for incident charges')" for="incident-gl-account"
                                :hint="__('Every bill charge from an incident report is booked to this account. Its number goes in GL Account and its name in Item Remarks of the BOS file.')">
                                <select name="incident_gl_account_id" id="incident-gl-account" @disabled(! $canEdit) class="{{ $input }} pr-10">
                                    <option value="">{{ __('Not picked yet') }}</option>
                                    @foreach ($glAccounts as $accountId => $accountLabel)
                                        <option value="{{ $accountId }}" @selected($accountId === $billing['incident_gl_account'])>{{ $accountLabel }}</option>
                                    @endforeach
                                </select>
                            </x-settings.field>
                        </x-settings.section>

                        <x-settings.section :title="__('Billing adjustments')"
                            :description="__('A trucker can ask for a positive or negative adjustment because of an earlier bill. Approver 01 reviews it, Approver 02 sets the final amount, and it goes on the next bill of the trucker. Who the approvers are is picked in the Approval Matrix.')">
                            <x-settings.field :label="__('GL account for billing adjustments')" for="adjustment-gl-account"
                                :hint="__('Every approved adjustment is booked to this account as a bill charge. Its number goes in GL Account and its name in Item Remarks of the BOS file. Without it, Approver 02 cannot approve.')">
                                <select name="adjustment_gl_account_id" id="adjustment-gl-account" @disabled(! $canEdit) class="{{ $input }} pr-10">
                                    <option value="">{{ __('Not picked yet') }}</option>
                                    @foreach ($glAccounts as $accountId => $accountLabel)
                                        <option value="{{ $accountId }}" @selected($accountId === $billing['adjustment_gl_account'])>{{ $accountLabel }}</option>
                                    @endforeach
                                </select>
                            </x-settings.field>
                        </x-settings.section>

                        <x-settings.section :title="__('Old trips')"
                            :description="__('A trip can be archived by hand in any status (the Archive trips permission): it leaves the Trips list but stays on its bill and in the reports, and the Archived filter still shows it. This setting only adds an automatic run for finished trips.')">
                            <x-settings.field :label="__('Archive finished trips after')" for="trip-archive-days" :unit="__('days')"
                                :hint="__('Counted from the delivery date. 0 means only people archive trips, by hand.')"
                                :detail="__('Only a cancelled trip, or a closed trip whose bill is paid and closed, is archived. A trip someone brought back is never archived again by this run.')">
                                <input type="number" name="trip_archive_days" id="trip-archive-days" min="0" max="3650" step="1" required value="{{ $billing['archive_days'] }}" @disabled(! $canEdit) class="{{ $input }}">
                            </x-settings.field>
                        </x-settings.section>

                        <x-settings.section :title="__('Trucker accounts')"
                            :description="__('An account can sign in for more than one trucking company (Master Data, Truckers, Accounts).')">
                            <x-settings.field :label="__('An account with several companies sees')" for="company-mode" stacked
                                :hint="__('One at a time: a Working for switch in the account menu, and every list is that company. Combined: trips, bills and incident reports of all its companies in the same lists. Drivers and crew are always kept for the company in use.')">
                                <select name="company_mode" id="company-mode" @disabled(! $canEdit) class="{{ $input }} pr-10">
                                    @foreach (\App\Models\Setting::COMPANY_MODES as $value => $label)
                                        <option value="{{ $value }}" @selected($value === $companyMode)>{{ __($label) }}</option>
                                    @endforeach
                                </select>
                            </x-settings.field>
                        </x-settings.section>

                        <x-settings.section :title="__('Own trucks')"
                            :description="__('Trucks of a trucker marked Internal. Their driver and crew are paid from Master Data, Salary matrix.')">
                            <x-settings.field :label="__('After a trip is closed')" for="internal-after-close" stacked
                                :hint="__('Applies to trips closed from now on.')">
                                <select name="internal_after_close" id="internal-after-close" @disabled(! $canEdit) class="{{ $input }} pr-10">
                                    @foreach (\App\Models\Setting::AFTER_CLOSE_CHOICES as $value => $label)
                                        <option value="{{ $value }}" @selected($value === $internal['after_close'])>{{ __($label) }}</option>
                                    @endforeach
                                </select>
                            </x-settings.field>

                            <x-settings.field :label="__('Pay period')" for="internal-pay-period"
                                :hint="__('How often the pay summary is made up.')"
                                :detail="__('The Crew Pay page opens on the last period that is over. It only groups trips by delivery date, so after a change check that no days are paid twice.')">
                                <select name="internal_pay_period" id="internal-pay-period" @disabled(! $canEdit) class="{{ $input }} pr-10">
                                    @foreach (\App\Models\Setting::PAY_PERIODS as $value => $label)
                                        <option value="{{ $value }}" @selected($value === $internal['pay_period'])>{{ __($label) }}</option>
                                    @endforeach
                                </select>
                            </x-settings.field>

                            {{-- One of the next three shows, by the pay period (settings.js). The others are
                                 only hidden, so Save keeps their values. --}}
                            <x-settings.field :label="__('Week starts on')" for="internal-pay-weekday" data-pay-field="weekly"
                                :class="$internal['pay_period'] === 'weekly' ? '' : 'hidden'"
                                :hint="__('The first delivery day of a week.')">
                                <select name="internal_pay_weekday" id="internal-pay-weekday" @disabled(! $canEdit) class="{{ $input }} pr-10">
                                    @foreach (\App\Models\Setting::WEEKDAYS as $number => $weekday)
                                        <option value="{{ $number }}" @selected($number === $internal['pay_weekday'])>{{ __($weekday) }}</option>
                                    @endforeach
                                </select>
                            </x-settings.field>

                            <x-settings.field :label="__('A period starts on')" for="internal-pay-anchor" data-pay-field="biweekly"
                                :class="$internal['pay_period'] === 'biweekly' ? '' : 'hidden'"
                                :hint="__('The first delivery day of any one period. The others follow every 14 days.')">
                                <input type="date" name="internal_pay_anchor" id="internal-pay-anchor" value="{{ $internal['pay_anchor'] }}" @disabled(! $canEdit) class="{{ $input }}">
                            </x-settings.field>

                            <x-settings.field :label="__('Month starts on day')" for="internal-pay-month-day" data-pay-field="monthly"
                                :class="$internal['pay_period'] === 'monthly' ? '' : 'hidden'"
                                :hint="__('1 is the calendar month. 26 runs from the 26th to the 25th.')">
                                <select name="internal_pay_month_day" id="internal-pay-month-day" @disabled(! $canEdit) class="{{ $input }} pr-10">
                                    @foreach (range(1, 28) as $day)
                                        <option value="{{ $day }}" @selected($day === $internal['pay_month_day'])>{{ $day }}</option>
                                    @endforeach
                                </select>
                            </x-settings.field>
                        </x-settings.section>

                        <x-settings.section :title="__('Stop files')"
                            :description="__('Which files the depot attaches to each stop, with an example of each and how many. They differ for Consignment and Outright stores.')">
                            <a href="{{ route('stop-file-types.index') }}" class="inline-flex items-center gap-1.5 rounded-full border border-gray-200 px-4 py-2 text-sm font-semibold text-gray-700 transition hover:bg-gray-100 focus:outline-none focus:ring-4 focus:ring-gray-200 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-700 dark:focus:ring-gray-700">{{ __('Open Stop Files') }}<svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14m-6-6 6 6-6 6" /></svg></a>
                        </x-settings.section>

                        <x-settings.section :title="__('Taxes')"
                            :description="__('Tax rates are not set here. Each trucker has a VAT code and a withholding tax code, and their bills take the rates of those codes.')">
                            <a href="{{ route('tax-codes.index') }}" class="inline-flex items-center gap-1.5 rounded-full border border-gray-200 px-4 py-2 text-sm font-semibold text-gray-700 transition hover:bg-gray-100 focus:outline-none focus:ring-4 focus:ring-gray-200 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-700 dark:focus:ring-gray-700">{{ __('Open Tax Codes') }}<svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14m-6-6 6 6-6 6" /></svg></a>
                        </x-settings.section>
                    </x-settings.panel>

                    {{-- Maps (resources/js/ui/map.js). The pins themselves are on Master Data, Stores and Depots. --}}
                    <x-settings.panel id="maps" :title="__('Maps')"
                        :description="__('Where the stores and depots are drawn: on a trip, on its tracking link and when a pin is placed in Master Data.')">
                        <x-settings.section :title="__('Show maps')"
                            :description="__('Maps are drawn by the visitor\'s own browser, which asks the map style\'s server for the pictures of the map.')">
                            <x-settings.field :label="__('Show maps')" for="maps-enabled" switch
                                :hint="__('Off: no map is drawn anywhere and nothing is asked of the map server.')"
                                :detail="__('The pins saved on stores and depots are kept either way. Turn it back on and the maps are there again.')">
                                <x-settings.switch name="maps_enabled" id="maps-enabled" :checked="$maps['enabled']" :disabled="! $canEdit" />
                            </x-settings.field>

                            <x-settings.field :label="__('Map on the tracking link')" for="maps-public-tracking" switch data-depends-on="maps-enabled"
                                :hint="__('Anyone with a trip\'s tracking link sees where its stores are.')"
                                :detail="__('Only the stores of the trip, as numbered pins. Never the depot, the rate or the driver. The visitor\'s browser then asks the map server for pictures, so that server sees their address.')">
                                <x-settings.switch name="maps_public_tracking" id="maps-public-tracking" :checked="$maps['public']" :disabled="! $canEdit" />
                            </x-settings.field>
                        </x-settings.section>

                        {{-- Live position (pages/driver-live.js on the driver's page, pages/trip-map.js for whoever watches). Opt in: all off. --}}
                        <x-settings.section :title="__('Live position')"
                            :description="__('The driver\'s phone reports where the truck is while its trip is on the road. The driver turns it on with Start driving and can stop it at any time. It only works while the driver\'s page is open on the phone with the screen on.')">
                            <x-settings.field :label="__('Record truck position')" for="maps-live" switch data-depends-on="maps-enabled"
                                :hint="__('Off: there is no Start driving button and no position is accepted.')"
                                :detail="__('Needs Show maps. Only the trip being driven is recorded, only while it is on the road, and only after the driver presses Start driving and allows location on the phone.')">
                                <x-settings.switch name="maps_live" id="maps-live" :checked="$live['live_saved']" :disabled="! $canEdit" />
                            </x-settings.field>

                            <x-settings.field :label="__('Send every')" for="maps-live-interval" :unit="__('seconds')" data-depends-on="maps-enabled maps-live"
                                :hint="__('30 to 300. Shorter is more exact and uses more battery and data.')">
                                <input type="number" name="maps_live_interval" id="maps-live-interval" min="30" max="300" step="1" required value="{{ $live['interval'] }}" @disabled(! $canEdit) class="{{ $input }}">
                            </x-settings.field>

                            <x-settings.field :label="__('Who sees the truck')" for="maps-live-audience" data-depends-on="maps-enabled maps-live"
                                :hint="__('On the trip page. Staff are everyone who can see all trips.')">
                                <select name="maps_live_audience" id="maps-live-audience" @disabled(! $canEdit) class="{{ $input }} pr-10">
                                    @foreach (\App\Models\Setting::LIVE_AUDIENCES as $value => $label)
                                        <option value="{{ $value }}" @selected($live['audience'] === $value)>{{ __($label) }}</option>
                                    @endforeach
                                </select>
                            </x-settings.field>

                            <x-settings.field :label="__('Show it on the tracking link')" for="maps-live-public" switch data-depends-on="maps-enabled maps-live maps-public-tracking"
                                :hint="__('Anyone with a trip\'s tracking link then sees roughly where its truck is.')"
                                :detail="__('Only while the trip is on the road, rounded to about 100 metres, with no trail. Needs Map on the tracking link. Leave it off unless customers really need it: it tells strangers where a loaded truck is.')">
                                <x-settings.switch name="maps_live_public" id="maps-live-public" :checked="$live['public']" :disabled="! $canEdit" />
                            </x-settings.field>

                            <x-settings.field :label="__('Keep the trail for')" for="maps-live-keep-days" :unit="__('days')" data-depends-on="maps-enabled maps-live"
                                :hint="__('0 keeps only the latest point of a trip. Older points are deleted every night.')">
                                <input type="number" name="maps_live_keep_days" id="maps-live-keep-days" min="0" max="90" step="1" required value="{{ $live['keep'] }}" @disabled(! $canEdit) class="{{ $input }}">
                            </x-settings.field>

                            <x-settings.field :label="__('Start trip button')" for="maps-started" switch
                                :hint="__('The driver presses it when the truck leaves. The time and place are kept with the trip.')"
                                :detail="__('Works without Record truck position. Shown only while the trip is on the road. The place is only read at the moment of the press, if the driver allows it.')">
                                <x-settings.switch name="maps_started" id="maps-started" :checked="$live['started_saved']" :disabled="! $canEdit" />
                            </x-settings.field>

                            <x-settings.field :label="__('I arrived button')" for="maps-arrived" switch
                                :hint="__('The driver presses it at each store. The time and place are kept with the stop.')"
                                :detail="__('Works without Record truck position. The place is only read at the moment of the press, if the driver allows it.')">
                                <x-settings.switch name="maps_arrived" id="maps-arrived" :checked="$live['arrived_saved']" :disabled="! $canEdit" />
                            </x-settings.field>
                        </x-settings.section>
                        <x-settings.section :title="__('Roads between stops')"
                            :description="__('Draws the planned route of a trip along the roads, from the starting point through each store in order. Without it, or when the route server does not answer, the stops are joined by a straight dashed line.')">
                            <x-settings.field :label="__('Follow the roads')" for="maps-routing" switch data-depends-on="maps-enabled"
                                :hint="__('Needs Show maps.')"
                                :detail="__('The visitor\'s browser asks the route server for the road line and sends it only the coordinates of the stops (no names, no prices). The built-in server is a free public one meant for light use.')">
                                <x-settings.switch name="maps_routing" id="maps-routing" :checked="$maps['routing_saved']" :disabled="! $canEdit" />
                            </x-settings.field>
                            <x-settings.field :label="__('Route server address')" for="maps-router" data-depends-on="maps-enabled maps-routing"
                                :hint="__('An OSRM style address starting with https:// and ending in /route/v1/driving. Empty = the built-in one.')"
                                :detail="__('Use it to move to a server of your own without a code change. The built-in one is :router', ['router' => $maps['router_default']])">
                                <input type="url" name="maps_router" id="maps-router" maxlength="300" value="{{ $maps['router_saved'] }}" placeholder="{{ $maps['router_default'] }}" @disabled(! $canEdit) class="{{ $input }}">
                            </x-settings.field>
                        </x-settings.section>
                        <x-settings.section :title="__('Map style')"
                            :description="__('Which map is drawn. The default is OpenFreeMap (OpenStreetMap data, free, no key).')">
                            <x-settings.field :label="__('Style address')" for="maps-style" data-depends-on="maps-enabled"
                                :hint="__('A MapLibre style JSON address starting with https://. Empty = the built-in map.')"
                                :detail="__('Use it to move to a map server of your own, or another provider, without a code change. The built-in one is :style', ['style' => $maps['style_default']])">
                                <input type="url" name="maps_style" id="maps-style" maxlength="300" value="{{ $maps['style_saved'] }}" placeholder="{{ $maps['style_default'] }}" @disabled(! $canEdit) class="{{ $input }}">
                            </x-settings.field>

                            @foreach ([
                                ['maps_center_lat', 'maps-center-lat', __('Map centre latitude'), $maps['lat_saved'], '12.8797'],
                                ['maps_center_lng', 'maps-center-lng', __('Map centre longitude'), $maps['lng_saved'], '121.774'],
                            ] as [$name, $id, $label, $value, $example])
                                <x-settings.field :label="$label" :for="$id" data-depends-on="maps-enabled" :hint="$loop->first ? __('Where an empty map looks first. Both empty = the Philippines.') : null">
                                    <input type="number" name="{{ $name }}" id="{{ $id }}" step="any" value="{{ $value }}" placeholder="{{ $example }}" @disabled(! $canEdit) class="{{ $input }}">
                                </x-settings.field>
                            @endforeach
                        </x-settings.section>
                    </x-settings.panel>

                    {{-- The three public text pages. Each is a collapsible block (Markdown; empty = the built-in text). --}}
                    <x-settings.panel id="public-pages" :title="__('Public pages')" cards="compact"
                        :description="__('The texts anyone can read, signed in or not. Open one to edit it.')">
                        {{-- The public Help and Support page: contact details + a Markdown help text. --}}
                        @include('settings.partials.support-card', ['support' => $support])

                        @include('settings.partials.legal-card', [
                            'page' => 'privacy-policy',
                            'heading' => __('Privacy policy'),
                            'description' => __('The public page customers read before they sign up: what is collected and why. Linked from the home page, the sign in and sign up pages and the account menu.'),
                            'legal' => $legal['privacy-policy'],
                        ])

                        @include('settings.partials.legal-card', [
                            'page' => 'terms-of-service',
                            'heading' => __('Terms of service'),
                            'description' => __('The public page with the rules of using the service. Linked from the same places as the privacy policy.'),
                            'legal' => $legal['terms-of-service'],
                        ])
                    </x-settings.panel>

                    @if ($canEdit)
                        {{-- Always in reach, whichever tab is open or however far it is scrolled. Any refused save shows
                             its reasons right above the button (filled in by settings.js). --}}
                        <div class="nav-lift sticky bottom-[calc(6.25rem+env(safe-area-inset-bottom))] z-30 mt-6 space-y-2 lg:bottom-4">
                            <div id="settings-errors" class="hidden rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-700 shadow-card dark:border-red-900 dark:bg-red-950 dark:text-red-300" role="alert"></div>

                            <div class="flex items-center justify-end gap-3 rounded-2xl border border-gray-200 bg-white/95 px-4 py-3 shadow-card-lift backdrop-blur dark:border-gray-700 dark:bg-gray-800/95">
                                {{-- How many fields differ from what is saved, over every tab (filled in by settings.js). --}}
                                <p id="settings-changes" class="mr-auto text-sm text-gray-500 dark:text-gray-400" aria-live="polite">{{ __('No unsaved changes') }}</p>
                                <button type="button" id="settings-discard" hidden class="rounded-full border border-gray-200 px-4 py-2.5 text-sm font-medium text-gray-700 transition hover:bg-gray-100 focus:outline-none focus:ring-4 focus:ring-gray-200 [&:not([hidden])]:inline-flex dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-700 dark:focus:ring-gray-700">
                                    {{ __('Discard changes') }}
                                </button>
                                <button type="submit" id="settings-submit" data-loading-label="{{ __('Saving...') }}" class="{{ $submitButton }}">
                                    {{ __('Save Configuration') }}
                                </button>
                            </div>
                        </div>
                    @endif
                </div>
            </div>
        </form>
    </div>

    @if ($canEdit)
        <x-edit-confirmation-modal
            title="{{ __('Confirm Save') }}"
            message="{{ __('Are you sure you want to save the system configuration?') }}"
            confirm-label="{{ __('Save Configuration') }}"
        />
    @endif

    @push('scripts')
        {{-- Page behaviour lives in resources/js/pages/settings.js; started by resources/js/ui/soft-nav.js. --}}
        <x-page-module name="settings" />
    @endpush
</x-app-layout>
