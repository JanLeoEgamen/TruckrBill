@php $limit = $limit ?? 6; @endphp
@php
    // Newest first. A day heading groups the events of one day; a status pill shows only where the
    // event MOVED the bill (the one before it, older, had another status), so a run of charges is not
    // a column of identical pills. A charge line is "description: amount": it is drawn as a signed amount.
    $now = \Illuminate\Support\Carbon::now();
    $list = $events->values();
    $rows = [];

    foreach ($list as $i => $event) {
        $at = \Illuminate\Support\Carbon::parse($event->created_at);
        $older = $list->get($i + 1);
        $isCharge = in_array($event->action, ['Charge added', 'Charge removed'], true);
        $charge = null;

        if ($isCharge && preg_match('/^(.*): (-?[\d,]+\.\d{2})(?: \((.*)\))?$/s', (string) $event->remarks, $m)) {
            $charge = ['what' => $m[1], 'amount' => (float) str_replace(',', '', $m[2]), 'note' => $m[3] ?? null];
        }

        $day = $at->isSameDay($now) ? __('Today') : ($at->isSameDay($now->copy()->subDay()) ? __('Yesterday') : $at->format('M j, Y'));

        $rows[] = [
            'event' => $event, 'time' => $at->format('g:i A'), 'day' => $day, 'key' => $at->toDateString(),
            'charge' => $charge, 'removed' => $event->action === 'Charge removed',
            'moved' => ! $isCharge && (! $older || $older->status !== $event->status),
        ];
    }

    $signed = fn (float $amount) => ($amount < 0 ? '−' : '+') . '₱' . number_format(abs($amount), 2);
    $hidden = max(0, count($rows) - $limit);
@endphp

<div x-data="{ all: false }">
    <ol class="space-y-0.5">
        @foreach ($rows as $i => $row)
            @php $event = $row['event']; $newDay = $i === 0 || $rows[$i - 1]['key'] !== $row['key']; @endphp

            @if ($newDay)
                <li @if ($i >= $limit) x-show="all" x-cloak @endif class="{{ $i === 0 ? '' : 'pt-3' }} pb-1.5 text-[11px] font-semibold uppercase tracking-wide text-gray-400 dark:text-gray-500">{{ $row['day'] }}</li>
            @endif

            <li @if ($i >= $limit) x-show="all" x-cloak @endif class="relative flex gap-3 text-sm">
                {{-- The rail: a line to the next (older) event, and a dot. The newest dot is the theme colour. --}}
                <div class="relative flex w-3 shrink-0 justify-center" aria-hidden="true">
                    @unless ($loop->last)
                        <span class="absolute bottom-[-0.375rem] top-3 w-px bg-gray-200 dark:bg-gray-700"></span>
                    @endunless
                    <span class="relative mt-1.5 h-2.5 w-2.5 rounded-full {{ $i === 0 ? 'bg-indigo-600 ring-4 ring-indigo-100 dark:ring-indigo-400/30' : ($row['moved'] ? 'bg-gray-400 dark:bg-gray-500' : 'bg-gray-300 dark:bg-gray-600') }}"></span>
                </div>

                <div class="min-w-0 flex-1 pb-3">
                    <div class="flex items-start justify-between gap-3">
                        <p class="min-w-0 break-words font-medium {{ $row['removed'] ? 'text-gray-500 dark:text-gray-400' : 'text-gray-900 dark:text-white' }}">{{ __($event->action) }}</p>
                        <time datetime="{{ \Illuminate\Support\Carbon::parse($event->created_at)->toIso8601String() }}" class="shrink-0 pt-0.5 text-xs tabular-nums text-gray-400 dark:text-gray-500">{{ $row['time'] }}</time>
                    </div>

                    <p class="text-xs text-gray-500 dark:text-gray-400">{{ trim((string) $event->user_name) ?: __('App') }}</p>

                    @if ($row['moved'] && isset($flow::STATUSES[$event->status]))
                        <x-work.status :status="$event->status" :label="$flow::STATUSES[$event->status]" class="mt-1" />
                    @endif

                    @if ($row['charge'])
                        <div class="mt-1 flex items-center justify-between gap-3 rounded-lg bg-gray-50 px-2.5 py-1.5 dark:bg-gray-800/60">
                            <span class="min-w-0 break-words {{ $row['removed'] ? 'text-gray-400 line-through dark:text-gray-500' : 'text-gray-700 dark:text-gray-200' }}">{{ $row['charge']['what'] }}</span>
                            <span class="shrink-0 font-semibold tabular-nums {{ $row['removed'] ? 'text-gray-400 line-through dark:text-gray-500' : ($row['charge']['amount'] < 0 ? 'text-rose-600 dark:text-rose-400' : 'text-emerald-600 dark:text-emerald-400') }}">{{ $signed($row['charge']['amount']) }}</span>
                        </div>
                        @if ($row['charge']['note'])
                            <p class="mt-0.5 break-words text-xs text-gray-500 dark:text-gray-400">{{ $row['charge']['note'] }}</p>
                        @endif
                    @elseif ($event->remarks)
                        <p class="mt-1 break-words rounded-lg bg-gray-50 px-2.5 py-1.5 text-gray-600 dark:bg-gray-800/60 dark:text-gray-300">{{ $event->remarks }}</p>
                    @endif
                </div>
            </li>
        @endforeach
    </ol>

    @if ($hidden > 0)
        <button type="button" x-on:click="all = ! all" x-bind:aria-expanded="all" class="mt-1 w-full rounded-lg border border-gray-200 px-3 py-1.5 text-xs font-medium text-gray-600 hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-gray-800">
            <span x-show="! all">{{ trans_choice('Show :count earlier event|Show :count earlier events', $hidden, ['count' => $hidden]) }}</span>
            <span x-show="all" x-cloak>{{ __('Show fewer') }}</span>
        </button>
    @endif
</div>
