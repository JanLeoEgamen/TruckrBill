{{-- The frame of every email. The name is the one from System Configuration; `mailerMessage` is the view's `$message`,
     which lets the header attach the logo. --}}
@props(['mailerMessage' => null])
<x-mail::layout>
<x-slot:header>
<x-mail::header :url="config('app.url')" :mailer-message="$mailerMessage">
{{ \App\Models\Setting::appName() }}
</x-mail::header>
</x-slot:header>

{!! $slot !!}

@isset($subcopy)
<x-slot:subcopy>
<x-mail::subcopy>
{!! $subcopy !!}
</x-mail::subcopy>
</x-slot:subcopy>
@endisset

<x-slot:footer>
<x-mail::footer>
{{ __('This message was sent automatically.') }} [{{ __('Help and support') }}]({{ route('support') }})

© {{ date('Y') }} {{ \App\Models\Setting::appName() }}
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
