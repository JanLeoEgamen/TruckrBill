<x-mail::message :mailer-message="$message ?? null">
<x-mail::eyebrow>{{ __('Invitation') }}</x-mail::eyebrow>

# {{ __('You are invited to :app', ['app' => \App\Models\Setting::appName()]) }}

{{ __(':name invited you to create an account.', ['name' => $inviter]) }}

<x-mail::details :rows="[__('Your role') => $role, __('Invited by') => $inviter]" />

<x-mail::button :url="$link">
{{ __('Create your account') }}
</x-mail::button>

<x-slot:subcopy>
{{ __('The link works once, only for this email address, and expires in :days days. If you did not expect it, you can ignore this email.', ['days' => \App\Models\Invitation::DAYS]) }}

{{ __('If the button does not work, copy this link into your browser:') }}
<span class="break-all">[{{ $link }}]({{ $link }})</span>
</x-slot:subcopy>
</x-mail::message>
