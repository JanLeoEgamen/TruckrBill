@props(['name', 'label', 'accept', 'hint' => null, 'multiple' => false, 'max' => null, 'required' => true])

{{-- A file field you can press or drop a file on. The real input covers the whole box, so dropping and
     the browser's "required" message work without a script; ui/work.js only shows the file's name.
     With `multiple` the field posts as name[] and takes up to `max` files: each pick adds a thumbnail
     above the box, which shrinks to "Add more" and leaves when the field is full. --}}
@if ($multiple)
<div data-drop-group data-drop-max="{{ $max }}">
    <ul data-drop-list class="mb-3 grid grid-cols-3 gap-3 empty:hidden sm:grid-cols-4"></ul>
@endif
<label {{ $attributes->class('dropzone group relative flex cursor-pointer flex-col items-center gap-1 data-[filled]:flex-row data-[filled]:justify-center data-[filled]:gap-2 data-[filled]:py-3 rounded-2xl border-2 border-dashed border-gray-300 px-4 py-6 text-center transition hover:border-indigo-400 hover:bg-indigo-50/50 dark:border-gray-600 dark:hover:bg-gray-700/40') }}>
    <svg data-drop-icon class="h-7 w-7 group-data-[filled]:h-5 group-data-[filled]:w-5 text-indigo-600 dark:text-indigo-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 16V4m0 0L7 9m5-5 5 5M4 16v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2" /></svg>
    @unless ($multiple)
        {{-- Shown instead of the arrow once a file is picked (app.css, .dropzone[data-picked]); the tick draws itself. --}}
        <svg data-drop-done class="hidden h-9 w-9 text-indigo-600 dark:text-indigo-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9" /><path class="drop-tick" d="m8 12.5 2.8 2.8L16 9.6" pathLength="1" /></svg>
    @endunless
    <span data-drop-text class="max-w-full break-all text-sm font-semibold text-gray-900 dark:text-white">{{ $label }}</span>
    @unless ($multiple)
        <span data-drop-meta class="hidden text-xs text-gray-500 dark:text-gray-400"></span>
    @endunless
    @if ($hint)
        <span data-drop-hint class="text-xs text-gray-500 group-data-[filled]:hidden dark:text-gray-400">{{ $hint }}</span>
    @endif
    <input type="file" name="{{ $name }}{{ $multiple ? '[]' : '' }}" @if ($multiple) multiple @endif accept="{{ $accept }}" @required($required) aria-label="{{ $label }}" class="absolute inset-0 h-full w-full cursor-pointer opacity-0">
</label>
@if ($multiple)
    <p data-drop-note role="status" class="mt-2 text-xs text-amber-700 empty:hidden dark:text-amber-300"></p>
</div>
@endif
