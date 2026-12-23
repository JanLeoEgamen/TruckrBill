{{-- The tag on a trip the depot sent out before the trucker confirmed it (trips.dispatched_unconfirmed). Amber, as a warning:
     the colour is a status, not the theme. --}}
<span {{ $attributes->class('inline-flex items-center whitespace-nowrap rounded-full border border-amber-400 bg-amber-50 px-2.5 py-0.5 text-xs font-semibold leading-5 text-amber-900 dark:border-amber-400/50 dark:bg-amber-400/10 dark:text-amber-200') }}
      title="{{ __('The depot dispatched this trip before the trucker confirmed it.') }}">{{ __('Not confirmed by trucker') }}</span>
