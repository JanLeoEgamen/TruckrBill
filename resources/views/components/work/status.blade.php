@props(['status', 'label'])

{{-- The app's status pill: a gray pill, the state told by the coloured dot (resources/css/app.css). --}}
<span data-status="{{ $status }}" {{ $attributes->class('inline-flex items-center whitespace-nowrap rounded-full bg-gray-100 px-2.5 py-0.5 text-xs font-semibold leading-5 text-gray-700 dark:bg-gray-700 dark:text-gray-200') }}>{{ __($label) }}</span>
