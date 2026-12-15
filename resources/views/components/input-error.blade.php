@props(['messages'])

@if ($messages)
    {{-- data-field-error: ui/field-errors.js shakes the field beside this message. --}}
    <ul data-field-error {{ $attributes->merge(['class' => 'text-sm text-red-600 dark:text-red-400 space-y-1']) }}>
        @foreach ((array) $messages as $message)
            <li>{{ $message }}</li>
        @endforeach
    </ul>
@endif
