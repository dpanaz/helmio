<x-app-layout>
    <x-slot name="header">
        <div>
            <p class="text-xs font-semibold uppercase tracking-[0.16em] text-blue-400">Helm Score category</p>
            <h2 class="mt-2 text-2xl font-semibold text-white">{{ $definition['label'] }}</h2>
        </div>
    </x-slot>

    <div class="min-h-screen bg-[#080d18] py-8">
        <div class="mx-auto max-w-3xl space-y-6 px-4 sm:px-6">
            <a href="{{ route('dashboard') }}" class="text-sm text-blue-300 hover:underline">← Back to the dashboard</a>

            @php
                $score = data_get($category, 'score');
                $hasScore = is_numeric($score);
            @endphp

            <section class="rounded-3xl border border-slate-800 bg-slate-900 p-6 shadow-lg sm:p-8">
                <p class="text-sm leading-6 text-slate-300">{{ $definition['summary'] }}</p>
                <p class="mt-6 text-5xl font-semibold tabular-nums text-white">{{ $hasScore ? round($score) : '—' }}</p>
                <p class="mt-2 text-sm text-slate-400">
                    {{ $hasScore ? data_get($category, 'label', 'Based on available data') : 'Not enough data to score this category' }}
                    @if ($calculatedFor)
                        · Review date {{ $calculatedFor->format('M j, Y') }}
                    @endif
                </p>
                @if ($hasScore)
                    <div class="mt-4 h-2.5 overflow-hidden rounded-full bg-slate-800" role="meter" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ round($score) }}" aria-label="{{ $definition['label'] }} score">
                        <div class="h-full rounded-full bg-blue-400" style="width: {{ min(100, max(0, (float) $score)) }}%"></div>
                    </div>
                @endif
            </section>

            <section class="rounded-3xl border border-slate-800 bg-slate-900 p-6 sm:p-8">
                <h3 class="text-lg font-semibold text-white">Why this score</h3>
                <ul class="mt-4 space-y-2 text-sm leading-6 text-slate-300">
                    @forelse (collect(data_get($category, 'reasons', []))->filter(fn ($reason) => is_string($reason) && $reason !== '') as $reason)
                        <li>{{ $reason }}</li>
                    @empty
                        <li>Helmio does not have a written explanation for this category yet. That does not mean the category is fine.</li>
                    @endforelse
                </ul>
                @foreach (collect(data_get($category, 'warnings', []))->filter(fn ($warning) => is_string($warning) || (is_array($warning) && isset($warning['message']))) as $warning)
                    <p class="mt-3 text-sm text-amber-300">{{ is_array($warning) ? $warning['message'] : $warning }}</p>
                @endforeach
            </section>

            @if (! empty($missingPrices))
                @include('admin.customers.partials.missing-prices')
            @endif

            @if ($findings->isNotEmpty())
                <section class="rounded-3xl border border-slate-800 bg-slate-900 p-6 sm:p-8">
                    <h3 class="text-lg font-semibold text-white">Open findings in this category</h3>
                    <ul class="mt-4 space-y-3">
                        @foreach ($findings as $finding)
                            <li class="rounded-2xl border border-slate-800 bg-slate-950 px-4 py-3">
                                <p class="font-medium text-white">{{ $finding->title }}</p>
                                <p class="mt-1 text-sm text-slate-400">{{ $finding->description }}</p>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            <a href="{{ route($definition['route']) }}" class="inline-flex rounded-xl bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-500">Open the full {{ strtolower($definition['label']) }} analysis →</a>
        </div>
    </div>
</x-app-layout>
