@props(['layout' => 'list'])

{{--
    How the app works, in four steps, for the signed-out pages. `list` = one under another, joined by a
    line, for a dark panel (beside the sign in form); `cards` = a row of cards (the landing page). The
    icons light up one after another.
--}}
@php
    $steps = [
        ['upload', __('Schedule'), __('Logistics uploads the deliveries.')],
        ['trips', __('Deliver'), __('Truckers confirm, the depot sends them out.')],
        ['bills', __('Bill'), __('Bills are made every week and approved online.')],
        ['roles', __('Get paid'), __('Send the invoice, then confirm the payment.')],
    ];
    $cards = $layout === 'cards';
@endphp

<ol data-stagger {{ $attributes->class($cards ? 'grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4' : '') }}>
    @foreach ($steps as [$icon, $title, $text])
        <li @class([
            'lift rounded-2xl bg-white p-5 shadow-card hover:shadow-card-lift dark:bg-gray-800' => $cards,
            'relative flex gap-4 pb-6 last:pb-0' => ! $cards,
        ])>
            {{-- The line to the next step. --}}
            @if (! $cards && ! $loop->last)
                <span class="absolute bottom-1 left-[1.3rem] top-12 w-0.5 rounded-full bg-white/20" aria-hidden="true"></span>
            @endif

            <span @class([
                'step-lit flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl border-[1.5px]',
                'border-accent bg-white text-indigo-700 dark:bg-gray-800 dark:text-indigo-300' => $cards,
                'border-white/25 bg-white/10 text-white' => ! $cards,
            ]) style="animation-delay: {{ $loop->index * 2 }}s">
                <x-ui.nav-icon :name="$icon" class="h-6 w-6" />
            </span>

            <div class="{{ $cards ? 'mt-4' : '' }}">
                <p @class(['text-sm font-semibold', 'text-gray-900 dark:text-white' => $cards, 'text-white' => ! $cards])>
                    <span class="{{ $cards ? 'text-indigo-700 dark:text-indigo-300' : 'text-indigo-300' }}">{{ $loop->iteration }}.</span> {{ $title }}
                </p>
                <p @class(['mt-0.5 text-sm', 'text-gray-600 dark:text-gray-400' => $cards, 'text-white/70' => ! $cards])>{{ $text }}</p>
            </div>
        </li>
    @endforeach
</ol>
