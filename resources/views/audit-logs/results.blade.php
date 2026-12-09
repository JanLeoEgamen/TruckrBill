{{-- The audit list (cards on phones, a table from md up) and its pager: the part of the page that
     resources/js/pages/audit-logs.js replaces after every search / filter / page click, so the
     controller returns this alone to an AJAX request. data-export-url keeps the Export CSV button in step. --}}
@php
    $th = 'border-b border-gray-100 bg-transparent px-4 py-3 text-left text-[11px] font-semibold uppercase tracking-wider text-gray-500 whitespace-nowrap dark:border-gray-700 dark:text-gray-400';
    $td = 'px-4 py-3 align-top text-sm text-gray-600 dark:text-gray-300';
@endphp
<div data-export-url="{{ $exportUrl }}" data-applied="{{ count($filters) }}">
    @if (! empty($filters['user']))
        <p class="mb-3 text-sm text-gray-500 dark:text-gray-400">{{ __('Showing one person only.') }}</p>
    @endif

        <div class="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-card dark:border-gray-700 dark:bg-gray-800">
            @if ($entries->isEmpty())
                <p class="p-10 text-center text-sm text-gray-500 dark:text-gray-400">{{ __('No entries match.') }}</p>
            @else
                {{-- Phones: one card per entry (a six column table only scrolls sideways there). From md up the
                     table below is shown instead; both print the same data. --}}
                <ul class="divide-y divide-gray-100 md:hidden dark:divide-gray-700" aria-label="{{ __('Audit Trail') }}">
                    @foreach ($entries as $entry)
                        @php($bad = $entry->outcome !== 'success')
                        <li class="space-y-2 p-4">
                            <div class="flex items-start justify-between gap-3">
                                <time class="text-xs tabular-nums text-gray-500 dark:text-gray-400" datetime="{{ \Illuminate\Support\Carbon::parse($entry->created_at)->toIso8601String() }}">{{ \Illuminate\Support\Carbon::parse($entry->created_at)->format('M j, Y H:i:s') }}</time>
                                <span class="inline-flex shrink-0 items-center rounded-md border px-2 py-0.5 text-xs font-medium {{ $bad ? 'border-red-200 text-red-700 dark:border-red-900 dark:text-red-400' : 'border-gray-200 text-gray-600 dark:border-gray-600 dark:text-gray-300' }}">{{ ucfirst($entry->outcome) }}@if ($entry->status) · {{ $entry->status }}@endif</span>
                            </div>

                            <p class="break-words text-sm text-gray-600 dark:text-gray-300">
                                <span class="font-medium text-gray-900 dark:text-white">{{ $entry->description }}</span>
                                @if ($entry->subject_label)
                                    <span class="text-gray-500 dark:text-gray-400">· {{ $entry->subject_label }}</span>
                                @endif
                            </p>

                            @if ($entry->message)
                                <p class="break-words text-xs text-gray-500 dark:text-gray-400">{{ $entry->message }}</p>
                            @endif

                            <div class="flex items-end justify-between gap-3">
                            <div class="flex min-w-0 flex-wrap items-center gap-x-3 gap-y-1 text-xs text-gray-500 dark:text-gray-400">
                                @if ($entry->user_id)
                                    <a href="{{ route('audit-logs.index', ['user' => $entry->user_id]) }}" class="font-medium text-gray-900 hover:underline dark:text-white">{{ $entry->user_name ?: __('Unknown') }}</a>
                                @else
                                    <span class="font-medium text-gray-900 dark:text-white">{{ $entry->user_name ?: ($entry->event === 'system' ? __('System') : __('Not signed in')) }}</span>
                                @endif
                                @if ($entry->ip)
                                    <span class="tabular-nums">{{ $entry->ip }}</span>
                                @endif
                                <span class="rounded border border-gray-200 px-1.5 text-[11px] uppercase tracking-wide dark:border-gray-600">{{ $entry->event }}</span>
                            </div>

                            <a href="{{ route('audit-logs.show', $entry->id) }}"
                               class="inline-flex min-h-10 shrink-0 items-center justify-center rounded-full border border-gray-200 px-3 py-1.5 text-sm font-medium text-slate-600 transition hover:bg-slate-100 hover:text-slate-900 focus:outline-none focus:ring-2 focus:ring-slate-300 dark:border-gray-600 dark:text-slate-400 dark:hover:bg-slate-700/40 dark:hover:text-slate-200">{{ __('Details') }}</a>
                            </div>
                        </li>
                    @endforeach
                </ul>

                <div class="hidden overflow-x-auto md:block">
                    <table id="audit-table" class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                        <thead class="bg-gray-50/70 dark:bg-gray-900/40">
                            <tr>
                                <th scope="col" class="{{ $th }}">{{ __('When') }}</th>
                                <th scope="col" class="{{ $th }}">{{ __('Person') }}</th>
                                <th scope="col" class="{{ $th }}">{{ __('Activity') }}</th>
                                <th scope="col" class="{{ $th }}">{{ __('Result') }}</th>
                                <th scope="col" class="{{ $th }} hidden xl:table-cell">{{ __('IP') }}</th>
                                <th scope="col" class="{{ $th }} text-right"><span class="sr-only">{{ __('Details') }}</span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                            @foreach ($entries as $entry)
                                @php($bad = $entry->outcome !== 'success')
                                <tr>
                                    <td class="{{ $td }} whitespace-nowrap tabular-nums">
                                        <time datetime="{{ \Illuminate\Support\Carbon::parse($entry->created_at)->toIso8601String() }}">{{ \Illuminate\Support\Carbon::parse($entry->created_at)->format('M j, Y H:i:s') }}</time>
                                    </td>
                                    <td class="{{ $td }}">
                                        @if ($entry->user_id)
                                            <a href="{{ route('audit-logs.index', ['user' => $entry->user_id]) }}"
                                               class="font-medium text-gray-900 hover:underline dark:text-white" title="{{ __('Everything this person did') }}">{{ $entry->user_name ?: __('Unknown') }}</a>
                                        @else
                                            <span class="font-medium text-gray-900 dark:text-white">{{ $entry->user_name ?: ($entry->event === 'system' ? __('System') : __('Not signed in')) }}</span>
                                        @endif
                                        @if ($entry->user_email)
                                            <span class="block text-xs text-gray-400 dark:text-gray-500">{{ $entry->user_email }}</span>
                                        @endif
                                        {{-- The IP column needs xl; narrower, it rides under the person. --}}
                                        @if ($entry->ip)
                                            <span class="block text-xs tabular-nums text-gray-400 xl:hidden dark:text-gray-500">{{ $entry->ip }}</span>
                                        @endif
                                    </td>
                                    <td class="{{ $td }}">
                                        <span class="font-medium text-gray-900 dark:text-white">{{ $entry->description }}</span>
                                        @if ($entry->subject_label)
                                            <span class="text-gray-500 dark:text-gray-400">· {{ $entry->subject_label }}</span>
                                        @endif
                                        @if ($entry->message)
                                            <span class="block text-xs text-gray-500 dark:text-gray-400">{{ $entry->message }}</span>
                                        @endif
                                        <span class="mt-0.5 inline-block rounded border border-gray-200 px-1.5 text-[11px] uppercase tracking-wide text-gray-500 dark:border-gray-600 dark:text-gray-400">{{ $entry->event }}</span>
                                    </td>
                                    <td class="{{ $td }} whitespace-nowrap">
                                        <span class="inline-flex items-center rounded-md border px-2 py-0.5 text-xs font-medium {{ $bad ? 'border-red-200 text-red-700 dark:border-red-900 dark:text-red-400' : 'border-gray-200 text-gray-600 dark:border-gray-600 dark:text-gray-300' }}">{{ ucfirst($entry->outcome) }}@if ($entry->status) · {{ $entry->status }}@endif</span>
                                    </td>
                                    <td class="{{ $td }} hidden whitespace-nowrap tabular-nums text-xs xl:table-cell">{{ $entry->ip ?: '—' }}</td>
                                    <td class="{{ $td }} text-right">
                                        <a href="{{ route('audit-logs.show', $entry->id) }}"
                                           class="rounded-full border border-gray-200 px-3 py-1.5 text-sm font-medium text-slate-600 transition hover:bg-slate-100 hover:text-slate-900 focus:outline-none focus:ring-2 focus:ring-slate-300 dark:border-gray-600 dark:text-slate-400 dark:hover:bg-slate-700/40 dark:hover:text-slate-200">{{ __('Details') }}</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        {{-- Always drawn (a single page too): the count and the rows-per-page choice are how the reader knows how much there is. --}}
        {{ $entries->links('pagination.numbered', ['always' => true, 'perPage' => $perPage, 'perPageLinks' => $perPageLinks]) }}
</div>
