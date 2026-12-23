@props(['flow'])

{{-- For whoever edits the approval matrix: an approval of this flow that nobody is picked for would wait until a Super Admin steps in. --}}
@can('manage approvals')
    @php
        $missing = collect(\App\Support\Approvals::emptyLevels())->filter(fn ($level) => \App\Support\Approvals::LEVELS[$level]['flow'] === $flow)
            ->map(fn ($level) => __(\App\Support\Approvals::LEVELS[$level]['label']))->values();
    @endphp

    @if ($missing->isNotEmpty())
        <div class="container mx-auto max-w-7xl px-4 pt-6 sm:px-6 lg:px-8">
            <div class="rounded-2xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900 dark:border-amber-700 dark:bg-amber-900/20 dark:text-amber-200" data-approvals-empty>
                {{ __('Nobody is picked for:') }} <strong>{{ $missing->implode(', ') }}</strong>.
                {{ __('Only a Super Admin can give it until someone is.') }}
                <a href="{{ route('approvals.index') }}" class="font-semibold underline">{{ __('Open the Approval Matrix') }}</a>
            </div>
        </div>
    @endif
@endcan
