<x-mail::message :mailer-message="$message ?? null">
<x-mail::eyebrow>{{ __('Notification') }}</x-mail::eyebrow>

# {{ $heading }}

@if ($text)
<x-mail::panel>
{{ $text }}
</x-mail::panel>
@endif

@if ($link)
<x-mail::button :url="$link">
{{ __('Open') }}
</x-mail::button>
@endif
</x-mail::message>
