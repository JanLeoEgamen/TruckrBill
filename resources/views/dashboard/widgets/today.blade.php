{{-- The big panel: what is being delivered today. Data: App\Support\Dashboard\Today. --}}
<div class="bg-hero flex h-full flex-col justify-center rounded-2xl px-6 py-7 text-white">
    <p class="text-xs font-semibold uppercase tracking-wider text-white/70">{{ $eyebrow }}</p>
    <h3 class="mt-2 text-2xl font-bold tracking-tight">{{ $title }}</h3>
    <p class="mt-2 text-sm text-white/80">{{ $text }}</p>
    <div class="mt-5 flex flex-wrap gap-2">
        @foreach ($actions as $action)
            <a href="{{ $action['url'] }}"
               class="inline-flex min-h-11 items-center rounded-full px-5 text-sm font-semibold transition focus:outline-none focus-visible:ring-4 focus-visible:ring-white/50 {{ $loop->first ? 'bg-white text-gray-900 hover:bg-gray-100' : 'border border-white/40 text-white hover:bg-white/10' }}">{{ $action['label'] }}</a>
        @endforeach
    </div>
</div>
