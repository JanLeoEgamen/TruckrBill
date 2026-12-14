@props(['name', 'label', 'accept', 'hint' => null])

{{-- A file field you can press or drop a file on. The real input covers the whole box, so dropping and
     the browser's "required" message work without a script; ui/work.js only shows the file's name. --}}
<label {{ $attributes->class('dropzone relative flex cursor-pointer flex-col items-center gap-1 rounded-2xl border-2 border-dashed border-gray-300 px-4 py-6 text-center transition hover:border-indigo-400 hover:bg-indigo-50/50 dark:border-gray-600 dark:hover:bg-gray-700/40') }}>
    <svg class="h-7 w-7 text-indigo-600 dark:text-indigo-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 16V4m0 0L7 9m5-5 5 5M4 16v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2" /></svg>
    <span data-drop-text class="max-w-full break-all text-sm font-semibold text-gray-900 dark:text-white">{{ $label }}</span>
    @if ($hint)
        <span class="text-xs text-gray-500 dark:text-gray-400">{{ $hint }}</span>
    @endif
    <input type="file" name="{{ $name }}" accept="{{ $accept }}" required aria-label="{{ $label }}" class="absolute inset-0 h-full w-full cursor-pointer opacity-0">
</label>
