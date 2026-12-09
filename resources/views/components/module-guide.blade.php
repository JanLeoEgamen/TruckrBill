{{--
    The "?" next to a page title: a step by step guide of that page (config/guides.php, by route
    name), animated like the Google Chat install guide. Each step draws a small mock of that part
    of the screen; its rows arrive one by one, the pointer glides onto the control, presses it and
    the result pops up. Alpine inline, no script file. `tick`: 1 mock, 2 rows, 3 pointer, 4 press,
    5 result. With prefers-reduced-motion everything is shown at once. Once per page.
--}}
@php
    // Route names contain dots, so no config('guides.' . $name).
    $guide = config('guides')[request()->route()?->getName()] ?? null;

    // What a step may depend on (System Configuration, mostly). Only asked for when a step names it.
    $isOn = fn (string $name) => match ($name) {
        'email' => \App\Models\Setting::emailNotifications(),
        'chat' => \App\Models\Setting::googleChatNotifications(),
        'chat.card' => \App\Support\GoogleChat::pageState(auth()->user()) !== null,
    };

    $steps = array_values(array_filter($guide['steps'] ?? [], function (array $step) use ($isOn) {
        [4 => $permission, 5 => $condition] = $step + [4 => null, 5 => null];

        if ($permission !== null && ! auth()->user()?->can($permission)) {
            return false;
        }

        return $condition === null || $isOn(ltrim($condition, '!')) !== str_starts_with($condition, '!');
    }));

    $count = count($steps);
    $fade = 'transition-all duration-500 motion-reduce:transition-none';
    $rowIn = "tick >= 2 ? 'translate-x-0 opacity-100' : '-translate-x-3 opacity-0'";
    $badge = 'inline-flex flex-shrink-0 items-center whitespace-nowrap rounded-full bg-gray-100 px-2 py-0.5 text-[10px] font-semibold text-gray-600 dark:bg-gray-700 dark:text-gray-200';

    // The control the step is about, with the pointer that presses it.
    $target = fn (string $label) => new \Illuminate\Support\HtmlString(
        '<span class="relative inline-flex max-w-full flex-shrink-0">'
        . '<span class="' . $fade . ' inline-flex items-center justify-center rounded-lg bg-accent px-3 py-1.5 text-center text-xs font-medium text-accent-on shadow-sm"'
        . ' x-bind:class="tick === 4 ? \'scale-95 ring-4 ring-gray-300 dark:ring-gray-600\' : \'\'">' . e(__($label)) . '</span>'
        . '<svg class="' . $fade . ' absolute left-1/2 top-1/2 z-10 h-6 w-6 text-gray-900 drop-shadow dark:text-white"'
        . ' x-bind:class="tick >= 3 ? \'translate-x-0 translate-y-0 opacity-100\' : \'translate-x-12 translate-y-10 opacity-0\'"'
        . ' viewBox="0 0 24 24" fill="currentColor" stroke="white" stroke-width="1"><path d="M5 3l14 8-6 2-3 6z" /></svg>'
        . '</span>'
    );
@endphp

@if ($count)
    {{-- The button is NOT here: it is the "?" in the top right corner (ui/account-bar), which app.css shows
         only while the page area holds this marker (a soft visit swaps the marker, so it follows the page). --}}
    <span data-module-guide hidden></span>

    <x-ui.modal name="module-guide" size="lg">
        <div x-data="{
                step: 0, last: {{ $count - 1 }}, tick: 0, timers: [],
                reduce: window.matchMedia('(prefers-reduced-motion: reduce)').matches,
                go(n) { this.step = n; this.play(); },
                stop() { this.timers.forEach(clearTimeout); this.timers = []; },
                play() {
                    this.stop(); this.tick = 0;
                    if (this.reduce) { this.tick = 5; return; }
                    [150, 500, 1300, 2100, 2600].forEach((ms, i) => this.timers.push(setTimeout(() => { this.tick = i + 1; }, ms)));
                },
            }"
            x-on:open-modal.window="$event.detail === 'module-guide' && go(0)"
            x-effect="if (! show) { stop(); }"
            x-bind:inert="! show"
            class="text-left text-base font-normal tracking-normal">

            <div class="flex items-center justify-between gap-3 border-b border-gray-100 px-6 py-4 dark:border-gray-700">
                <h3 class="text-lg font-semibold text-gray-900 dark:text-white">{{ __('Guide: :page', ['page' => __($guide['title'])]) }}</h3>
                <button type="button" x-on:click="show = false"
                        class="rounded-full border border-gray-200 p-2 text-gray-500 transition hover:bg-gray-100 hover:text-gray-900 focus:outline-none focus:ring-4 focus:ring-gray-200 dark:border-gray-600 dark:text-gray-400 dark:hover:bg-gray-700 dark:hover:text-white">
                    <span class="sr-only">{{ __('Close') }}</span>
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 6L6 18M6 6l12 12" /></svg>
                </button>
            </div>

            <div class="p-6">
                <p class="text-xs font-medium uppercase tracking-wide text-gray-500 dark:text-gray-400">
                    {{ __('Step') }} <span x-text="step + 1">1</span> / {{ $count }}
                </p>

                @foreach ($steps as $index => [$title, $text, $control, [$type, $heading, $mark, $rows, $result]])
                    <div x-show="step === {{ $index }}" x-cloak x-transition:enter="transition duration-300 motion-reduce:transition-none" x-transition:enter-start="opacity-0 translate-x-3" x-transition:enter-end="opacity-100 translate-x-0">
                        <h4 class="mt-1 text-base font-semibold text-gray-900 dark:text-white">{{ __($title) }}</h4>
                        <p class="mt-1 min-h-[3.75rem] text-sm text-gray-600 dark:text-gray-400">{{ __($text) }}</p>

                        <div class="relative mt-3 flex h-64 items-center justify-center overflow-hidden rounded-xl border border-gray-200 bg-gray-50 p-3 dark:border-gray-700 dark:bg-gray-900/40" aria-hidden="true">
                            <div class="{{ $fade }} w-72 max-w-full rounded-xl border border-gray-200 bg-white text-xs text-gray-700 shadow-card dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200"
                                 x-bind:class="tick >= 1 ? 'translate-y-0 opacity-100' : 'translate-y-4 opacity-0'">

                                @if ($type === 'tabs')
                                    <div class="flex items-center gap-2 border-b border-gray-100 px-3 py-2 dark:border-gray-700">
                                        {!! $target($control) !!}
                                        @foreach (explode('|', $heading) as $tab)
                                            <span class="truncate px-1 text-gray-400">{{ __($tab) }}</span>
                                        @endforeach
                                    </div>
                                @elseif ($type === 'list')
                                    <div class="flex items-center gap-2 border-b border-gray-100 px-3 py-2 dark:border-gray-700">
                                        <span class="flex min-w-0 flex-1 items-center gap-1.5 rounded-lg border border-gray-200 px-2 py-1.5 text-gray-500 dark:border-gray-600 dark:text-gray-400">
                                            <svg class="h-3.5 w-3.5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" d="M21 21l-4.35-4.35M17 11a6 6 0 11-12 0 6 6 0 0112 0z" /></svg>
                                            <span class="truncate">{{ __($heading) }}</span>
                                        </span>
                                        @if ($mark === 'top') {!! $target($control) !!} @endif
                                    </div>
                                @else
                                    <div class="flex items-center justify-between gap-2 border-b border-gray-100 px-3 py-2 dark:border-gray-700">
                                        <span class="truncate text-sm font-semibold text-gray-900 dark:text-white">{{ __($heading) }}</span>
                                        @if ($mark) <span class="{{ $badge }}">{{ __($mark) }}</span> @endif
                                    </div>
                                @endif

                                @if ($type === 'form')                                @elseif ($type === 'form')
                                    <div class="space-y-1.5 px-3 py-2">
                                        @foreach ($rows as $number => $row)
                                            @php([$label, $value] = explode('|', $row))
                                            <div>
                                                <p class="text-[10px] font-medium text-gray-500 dark:text-gray-400">{{ __($label) }}</p>
                                                <div class="mt-0.5 rounded-lg border border-gray-200 px-2 py-1 dark:border-gray-600">
                                                    <span class="{{ $fade }} block truncate" style="transition-delay: {{ $number * 200 }}ms" x-bind:class="{{ $rowIn }}">{{ __($value) }}</span>
                                                </div>
                                            </div>
                                        @endforeach
                                        <div class="flex justify-end pt-0.5">{!! $target($control) !!}</div>
                                    </div>
                                @else
                                    <div class="divide-y divide-gray-100 px-3 dark:divide-gray-700">
                                        @foreach ($rows as $number => $row)
                                            @php([$left, $right] = explode('|', $row))
                                            <div class="{{ $fade }} flex items-center justify-between gap-2 py-2" style="transition-delay: {{ $number * 150 }}ms" x-bind:class="{{ $rowIn }}">
                                                <span class="truncate">{{ __($left) }}</span>
                                                <span class="flex flex-shrink-0 items-center gap-2">
                                                    @if ($type === 'list' && $right !== '') <span class="{{ $badge }}">{{ __($right) }}</span>
                                                    @elseif ($right !== '') <span class="font-semibold tabular-nums">{{ __($right) }}</span>
                                                    @endif
                                                    @if ($type === 'list' && $mark === 'row' && $number === 0) {!! $target($control) !!} @endif
                                                </span>
                                            </div>
                                        @endforeach
                                    </div>
                                    @if ($type === 'card')
                                        <div class="flex justify-end px-3 pb-3 pt-1">{!! $target($control) !!}</div>
                                    @endif
                                @endif
                            </div>

                            @if ($result)
                                <div class="{{ $fade }} absolute right-2 top-2 flex items-center gap-1.5 rounded-lg border-l-4 border-green-500 bg-white px-3 py-1.5 text-xs font-medium text-gray-800 shadow-lg dark:bg-gray-800 dark:text-gray-100"
                                     x-bind:class="tick >= 5 ? 'translate-x-0 opacity-100' : 'translate-x-6 opacity-0'">
                                    ✓ {{ __($result) }}
                                </div>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-gray-100 px-6 py-4 dark:border-gray-700">
                <div class="flex items-center gap-2" aria-hidden="true">
                    @for ($dot = 0; $dot < $count; $dot++)
                        <span class="h-2 rounded-full transition-all duration-300 motion-reduce:transition-none"
                              x-bind:class="step === {{ $dot }} ? 'w-6 bg-accent' : 'w-2 bg-gray-300 dark:bg-gray-600'"></span>
                    @endfor
                </div>

                <div class="flex items-center gap-3">
                    <button type="button" x-on:click="go(step - 1)" x-show="step > 0" x-cloak
                            class="rounded-full border border-gray-300 bg-white px-5 py-2.5 text-sm font-medium text-gray-700 transition hover:bg-gray-100 focus:outline-none focus:ring-4 focus:ring-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 dark:hover:bg-gray-600">{{ __('Back') }}</button>
                    <x-primary-button type="button" x-show="step < last" x-on:click="go(step + 1)">{{ __('Next') }}</x-primary-button>
                    <x-primary-button type="button" x-show="step === last" x-cloak x-on:click="show = false">{{ __('Got it') }}</x-primary-button>
                </div>
            </div>
        </div>
    </x-ui.modal>
@endif
