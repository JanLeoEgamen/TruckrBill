<x-mail::message>
# {{ __('You are invited to :app', ['app' => \App\Models\Setting::appName()]) }}

{{ __(':name invited you to create an account with the :role role.', ['name' => $inviter, 'role' => $role]) }}

<x-mail::button :url="$link">
{{ __('Create your account') }}
</x-mail::button>

{{ __('The link works once, only for this email address, and expires in :days days. If you did not expect it, you can ignore this email.', ['days' => \App\Models\Invitation::DAYS]) }}

{{ \App\Models\Setting::appName() }}
</x-mail::message>
