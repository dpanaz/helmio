<x-app-layout>
    <x-slot name="header"><h2 class="text-2xl font-semibold text-white">Your portfolio overview</h2></x-slot>
    {{-- Server-rendered graphs appear on initial HTML load; animation needs no JavaScript or scroll event. --}}
    <style>
        @keyframes helmio-graph-reveal {
            from { transform: scaleX(0); }
            to { transform: scaleX(1); }
        }
        @keyframes helmio-dial-reveal {
            from { opacity: .55; transform: scale(.92); }
            to { opacity: 1; transform: scale(1); }
        }
        @keyframes helmio-dial-fill {
            from { stroke-dashoffset: 565.49; }
            to { stroke-dashoffset: var(--helmio-score-offset); }
        }
        .helmio-score-progress {
            stroke-dasharray: 565.49;
            stroke-dashoffset: var(--helmio-score-offset);
            animation: helmio-dial-fill 1150ms cubic-bezier(.2,.75,.25,1) both;
        }
        .helmio-category-graph {
            transform-origin: left center;
            animation: helmio-graph-reveal 650ms ease-out both;
        }
        .helmio-score-dial {
            animation: helmio-dial-reveal 650ms ease-out both;
        }
        @media (prefers-reduced-motion: reduce) {
            .helmio-category-graph, .helmio-score-dial, .helmio-score-progress { animation: none; }
        }
    </style>
    <div class="bg-[#080d18] min-h-screen py-8">
        <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6">
            @if (($unreadSupportCount ?? 0) > 0)
                <a href="{{ route('support.index') }}" class="block rounded-xl border border-blue-500/30 p-4 text-blue-200">You have a new message from Helmio Support.</a>
            @endif
            <div class="flex flex-wrap items-end justify-between gap-4 pb-2">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.2em] text-blue-400">Helmio dashboard</p>
                    <h1 class="mt-2 text-3xl font-semibold tracking-tight text-white">Your investment overview</h1>
                    <p class="mt-2 text-sm text-slate-400">Your portfolio health, priorities, and next steps in one place.</p>
                </div>
                <a href="{{ route('accounts.index') }}" class="rounded-xl border border-slate-700 bg-slate-900 px-4 py-2 text-sm font-medium text-blue-200 hover:border-blue-500">View accounts →</a>
                <a href="{{ route('statements.create') }}" class="rounded-xl bg-blue-600 px-4 py-2 text-sm font-medium text-white hover:bg-blue-500">Upload a statement</a>
            </div>

            @php
                $dashboardHelm = $dashboard['helm'] ?? [];
                $dashboardScore = data_get($dashboardHelm, 'overall_score');
                $dashboardCategories = collect(data_get($dashboardHelm, 'categories', []))
                    ->filter(fn ($category) => is_array($category));
                $dashboardFindings = collect($dashboard['openFindings'] ?? []);
                $dashboardComparison = $dashboard['auditComparison'] ?? [];
            @endphp

            @php
                $dashboardAnalysis = $dashboard['analysisRun'] ?? null;
                $dashboardUpdating = $dashboardAnalysis && ! in_array($dashboardAnalysis->status, ['ready', 'failed'], true);
            @endphp
            @if ($dashboardUpdating)
                <p role="status" class="rounded-xl border border-blue-500/30 bg-blue-950/30 px-4 py-3 text-sm text-blue-200">Your review is updating. Results below are from the last completed review.</p>
            @elseif (data_get($dashboardAnalysis, 'status') === 'failed')
                <a href="{{ route('dashboard.review-status') }}" class="block rounded-xl border border-amber-500/30 bg-amber-950/30 px-4 py-3 text-sm text-amber-200 transition hover:border-amber-400/60">
                    <p role="alert">The latest review could not finish. Any results below are from an earlier review.</p>
                    <p class="mt-1 text-xs font-semibold text-amber-100">See what happened and what you can do →</p>
                </a>
            @endif

            @if (session('status'))
                <p role="status" class="rounded-xl border border-blue-500/30 bg-blue-950/30 px-4 py-3 text-sm text-blue-200">{{ session('status') }}</p>
            @endif

            {{-- Helm dial with the score timeline beneath it, category health on the right. --}}
            <section aria-label="Helm Score and category health" class="grid overflow-hidden rounded-3xl border border-slate-800 bg-slate-900 shadow-xl lg:grid-cols-[minmax(22rem,1fr)_minmax(0,1.35fr)]">
                <div class="flex min-w-0 flex-col border-b border-slate-800 bg-gradient-to-b from-[#14294c] to-slate-900 lg:border-b-0 lg:border-r">
                    <div class="flex flex-col items-center px-6 pt-9 text-center">
                    <p class="text-sm font-semibold uppercase tracking-[0.16em] text-blue-300">Your Helm Score</p>
                    @php
                        $dialColor = match (true) { ! is_numeric($dashboardScore) => '#64748b', (float) $dashboardScore >= 80 => '#22c55e', (float) $dashboardScore >= 70 => '#3b82f6', (float) $dashboardScore >= 60 => '#f59e0b', (float) $dashboardScore >= 40 => '#f97316', default => '#ef4444' };
                        $dialPercent = is_numeric($dashboardScore) ? min(100, max(0, (float) $dashboardScore)) : 0;
                    @endphp
                    <div class="helmio-score-dial relative mt-5 flex h-60 w-60 items-center justify-center" role="img" aria-label="Helm Score: {{ is_numeric($dashboardScore) ? round($dashboardScore).' out of 100' : 'Not assessed' }}">
                        <div aria-hidden="true" class="absolute inset-6 rounded-full blur-2xl opacity-25" style="background: {{ $dialColor }}"></div>
                        <svg aria-hidden="true" viewBox="0 0 240 240" class="absolute inset-0 h-full w-full -rotate-90">
                            <circle cx="120" cy="120" r="109" fill="none" stroke="#ffffff" stroke-opacity=".09" stroke-width="1" stroke-dasharray="2 10" />
                            <circle cx="120" cy="120" r="90" fill="none" stroke="#25364e" stroke-width="16" />
                            <circle cx="120" cy="120" r="90" fill="none" stroke="{{ $dialColor }}" stroke-opacity=".14" stroke-width="24" />
                            <circle class="helmio-score-progress" cx="120" cy="120" r="90" fill="none" stroke="{{ $dialColor }}" stroke-width="16" stroke-linecap="round" style="--helmio-score-offset: {{ round(565.49 * (1 - $dialPercent / 100), 3) }};" />
                            <circle cx="120" cy="120" r="73" fill="none" stroke="#ffffff" stroke-opacity=".08" stroke-width="1" />
                        </svg>
                        <div class="relative flex h-36 w-36 flex-col items-center justify-center rounded-full border border-white/10 bg-[#0f1b30] text-center shadow-2xl">
                            <span class="text-[10px] font-semibold uppercase tracking-[.22em] text-slate-400">Helm Score</span>
                            <span class="mt-1 text-6xl font-bold tracking-tight tabular-nums text-white">{{ is_numeric($dashboardScore) ? round($dashboardScore) : '—' }}</span>
                            <span class="mt-1 text-xs text-slate-400">{{ is_numeric($dashboardScore) ? 'out of 100' : 'Not assessed' }}</span>
                        </div>
                    </div>
                    <p class="mt-5 text-lg font-semibold text-white">{{ is_numeric($dashboardScore) ? data_get($dashboardHelm, 'overall_label', 'Based on available data') : 'Building your score' }}</p>
                    <p class="mt-2 text-xs text-slate-400">Based on available portfolio data</p>
                    </div>
                    <div class="mt-7 w-full border-t border-white/10 px-6 pb-8 pt-6">
                    @php
                        $scoreHistoryPoints = collect($scoreHistory ?? [])->filter(fn ($point) => is_numeric($point->overall_score))->values();
                        $showScoreHistory = $scoreHistoryPoints->count() >= 2;
                    @endphp
                    @if ($showScoreHistory)
                        <p class="text-sm font-semibold text-white">Helm Score over time</p>
                        <p class="mt-1 text-xs text-slate-400">Each point is a saved review. The newest is on the right.</p>
                        @php
                            $chartScores = $scoreHistoryPoints->map(fn ($point) => (float) $point->overall_score)->all();
                            $chartCount = count($chartScores);
                            $chartWidth = 280;
                            $chartHeight = 96;
                            $chartPad = 8;
                            $coords = [];
                            foreach ($chartScores as $index => $chartScore) {
                                $x = $chartCount === 1 ? $chartWidth / 2 : $chartPad + ($index / ($chartCount - 1)) * ($chartWidth - ($chartPad * 2));
                                $y = $chartPad + (1 - (min(100, max(0, $chartScore)) / 100)) * ($chartHeight - ($chartPad * 2));
                                $coords[] = round($x, 1).','.round($y, 1);
                            }
                        @endphp
                        <svg viewBox="0 0 {{ $chartWidth }} {{ $chartHeight }}" class="mt-4 block h-auto w-full" style="aspect-ratio: {{ $chartWidth }} / {{ $chartHeight }}" role="img" aria-label="Helm Score history from {{ round($chartScores[0]) }} to {{ round($chartScores[$chartCount - 1]) }}">
                            <line x1="0" y1="{{ $chartHeight - 8 }}" x2="{{ $chartWidth }}" y2="{{ $chartHeight - 8 }}" stroke="#1e293b" stroke-width="1" />
                            <polyline fill="none" stroke="#60a5fa" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" points="{{ implode(' ', $coords) }}" />
                            @foreach ($coords as $coord)
                                @php [$cx, $cy] = explode(',', $coord); @endphp
                                <circle cx="{{ $cx }}" cy="{{ $cy }}" r="3.5" fill="#bfdbfe" />
                            @endforeach
                        </svg>
                        <p class="mt-2 text-xs text-slate-500">{{ $scoreHistoryPoints->first()->calculated_for_date?->format('M j, Y') ?? 'Earlier' }} → {{ $scoreHistoryPoints->last()->calculated_for_date?->format('M j, Y') ?? 'Latest' }}</p>
                    @else
                        <p class="text-sm font-semibold text-white">Category breakdown</p>
                        <p class="mt-1 text-xs text-slate-400">A score history chart will replace this after a second saved review.</p>
                        <div class="mt-4 space-y-3">
                            @forelse ($dashboardCategories as $key => $category)
                                @php
                                    $breakdownScore = data_get($category, 'score');
                                    $breakdownHasScore = is_numeric($breakdownScore);
                                    $breakdownPercent = $breakdownHasScore ? min(100, max(0, (float) $breakdownScore)) : 0;
                                @endphp
                                <div>
                                    <div class="mb-1 flex justify-between text-xs text-slate-300">
                                        <span>{{ $key === 'risk' ? 'Risk Management' : str($key)->replace('_', ' ')->title() }}</span>
                                        <span class="tabular-nums">{{ $breakdownHasScore ? round($breakdownScore) : '—' }}</span>
                                    </div>
                                    <div class="h-1.5 overflow-hidden rounded-full bg-slate-800">
                                        @if ($breakdownHasScore)
                                            <div class="h-full rounded-full bg-blue-400" style="width: {{ $breakdownPercent }}%"></div>
                                        @endif
                                    </div>
                                </div>
                            @empty
                                <p class="text-sm text-slate-400">Category scores will appear after the first completed review.</p>
                            @endforelse
                        </div>
                    @endif
                    </div>
                </div>
                <div class="min-w-0 p-6 sm:p-8">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <h2 class="text-xl font-semibold text-white">Portfolio health</h2>
                            <p class="mt-1 text-sm text-slate-400">See which areas need attention at a glance.</p>
                        </div>
                        <div class="flex flex-wrap gap-x-3 gap-y-1 text-xs text-slate-300" aria-label="Score color legend">
                            <span><span class="text-emerald-400">●</span> Strong 80+</span>
                            <span><span class="text-blue-400">●</span> Good 70–79</span>
                            <span><span class="text-amber-400">●</span> Watch 60–69</span>
                            <span><span class="text-orange-400">●</span> Concern 40–59</span>
                            <span><span class="text-red-400">●</span> Critical 0–39</span>
                            <span><span class="text-slate-400">●</span> Unknown</span>
                        </div>
                    </div>
                    @if ($dashboardCategories->isNotEmpty())
                        <div class="mt-7 space-y-5">
                            @foreach ($dashboardCategories as $key => $category)
                                @php
                                    $categoryScore = data_get($category, 'score');
                                    $categoryHasScore = is_numeric($categoryScore);
                                    $categoryPercent = $categoryHasScore ? min(100, max(0, (float) $categoryScore)) : 0;
                                    $categoryColor = match (true) { ! $categoryHasScore => '#64748b', $categoryPercent >= 80 => '#22c55e', $categoryPercent >= 70 => '#3b82f6', $categoryPercent >= 60 => '#f59e0b', $categoryPercent >= 40 => '#f97316', default => '#ef4444' };
                                    $categoryStatus = match (true) { ! $categoryHasScore => 'Not assessed', $categoryPercent >= 80 => 'Strong', $categoryPercent >= 70 => 'Good', $categoryPercent >= 60 => 'Watch', $categoryPercent >= 40 => 'Concern', default => 'Critical' };
                                @endphp
                                <a href="{{ route('dashboard.categories.show', $key) }}" class="block rounded-xl px-2 py-1 transition hover:bg-slate-800/70">
                                    <div class="mb-2 flex flex-wrap items-center justify-between gap-2 text-sm">
                                        <span class="font-semibold text-slate-100">{{ $key === 'risk' ? 'Risk Management' : str($key)->replace('_', ' ')->title() }}</span>
                                        <span class="font-medium tabular-nums" style="color: {{ $categoryColor }}">{{ $categoryStatus }} · {{ $categoryHasScore ? round($categoryScore).'/100' : '—' }}</span>
                                    </div>
                                    <div class="h-2.5 overflow-hidden rounded-full bg-slate-800" role="meter" aria-label="{{ str($key)->replace('_', ' ')->title() }} score" aria-valuemin="0" aria-valuemax="100" @if ($categoryHasScore) aria-valuenow="{{ round($categoryPercent) }}" @else aria-valuetext="Not assessed" @endif>
                                        @if ($categoryHasScore)
                                            <div class="helmio-category-graph h-full rounded-full" style="width: {{ $categoryPercent }}%; background-color: {{ $categoryColor }}"></div>
                                        @endif
                                    </div>
                                </a>
                            @endforeach
                        </div>
                    @else
                        <p class="mt-8 text-sm text-slate-400">Category results will appear after your first completed analysis.</p>
                    @endif
                    <p class="mt-6 text-xs text-slate-400">Scores are indicators, not a guarantee of investment performance. Unassessed categories are not scored as zero.</p>
                </div>
            </section>

            @php $mix = collect($diversificationOverview['mix'] ?? []); @endphp
            <section aria-label="Diversification overview" class="rounded-3xl border border-slate-800 bg-slate-900 p-6 shadow-lg sm:p-8">
                <div class="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h2 class="text-xl font-semibold text-white">Diversification at a glance</h2>
                        <p class="mt-1 text-sm text-slate-400">A quick look at the mix, before the full diversification review.</p>
                    </div>
                    <a href="{{ route('analytics.diversification') }}" class="text-sm font-medium text-blue-300 hover:underline">Full diversification →</a>
                </div>
                @if ($diversificationOverview['available'] ?? false)
                    <p class="mt-4 text-sm leading-6 text-slate-200">{{ $diversificationOverview['takeaway'] }}</p>
                    <div class="mt-5 grid gap-6 lg:grid-cols-3">
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-[0.14em] text-slate-500">Asset mix</p>
                            <div class="mt-3 flex h-2.5 overflow-hidden rounded-full bg-slate-800">
                                @foreach ($mix as $slice)
                                    <div class="h-full" style="width: {{ round(($slice['weight'] ?? 0) * 100, 2) }}%; background: hsl({{ ($loop->index * 48) % 360 }} 70% 55%)" title="{{ $slice['label'] }}"></div>
                                @endforeach
                            </div>
                            <ul class="mt-3 space-y-1 text-sm text-slate-300">
                                @foreach ($mix->take(5) as $slice)
                                    <li class="flex justify-between gap-3"><span>{{ $slice['label'] }}</span><span class="tabular-nums text-slate-400">{{ round(($slice['weight'] ?? 0) * 100) }}%</span></li>
                                @endforeach
                            </ul>
                        </div>
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-[0.14em] text-slate-500">Largest positions</p>
                            <ul class="mt-3 space-y-2 text-sm text-slate-200">
                                @foreach ($diversificationOverview['concentrations'] ?? [] as $position)
                                    <li class="flex justify-between gap-3"><span class="truncate">{{ $position['name'] }}</span><span class="tabular-nums text-slate-400">{{ round(($position['weight'] ?? 0) * 100) }}%</span></li>
                                @endforeach
                            </ul>
                        </div>
                        <div class="space-y-3 text-sm text-slate-300">
                            <p class="text-xs font-semibold uppercase tracking-[0.14em] text-slate-500">Sector and geography</p>
                            @if (! empty($diversificationOverview['top_sector']))
                                <p>Largest sector: {{ $diversificationOverview['top_sector']['label'] }} · {{ round($diversificationOverview['top_sector']['weight'] * 100) }}%</p>
                            @else
                                <p>Sector data is not on file for these holdings.</p>
                            @endif
                            @if ($diversificationOverview['geography_available'] ?? false)
                                <p>Largest geography we can see: {{ $diversificationOverview['geography']['label'] }} · {{ round($diversificationOverview['geography']['weight'] * 100) }}%</p>
                            @else
                                <p>Geography is not reported for these holdings.</p>
                            @endif
                        </div>
                    </div>
                @else
                    <p class="mt-4 text-sm text-slate-400">{{ $diversificationOverview['takeaway'] ?? 'Diversification will appear after holdings are imported.' }}</p>
                @endif
            </section>

            <section aria-label="Questions for your advisor" class="rounded-3xl border border-slate-800 bg-slate-900 p-6 shadow-lg sm:p-8">
                <h2 class="text-xl font-semibold text-white">Top 3 questions to ask your advisor</h2>
                <p class="mt-1 text-sm text-slate-400">Drawn from your latest review when one is available. Otherwise they come from the portfolio on file.</p>
                <ol class="mt-5 space-y-3">
                    @foreach ($advisorQuestions ?? [] as $item)
                        <li class="rounded-2xl border border-slate-800 bg-slate-950 px-4 py-3">
                            <a href="{{ route('ask-helmio.create', ['question' => $item['question']]) }}" class="font-medium text-blue-200 hover:underline">{{ $item['question'] }}</a>
                            <p class="mt-1 text-xs text-slate-500">{{ $item['source'] === 'review' ? 'From your latest review' : 'From your current portfolio' }} · Opens Ask Helmio</p>
                        </li>
                    @endforeach
                </ol>
            </section>

            <section aria-label="Portfolio snapshot" class="grid gap-4 sm:grid-cols-3">
                <div class="rounded-2xl border border-slate-800 bg-slate-900 p-5 shadow-lg">
                    <p class="text-sm text-slate-400">Portfolio value</p>
                    <p class="mt-3 text-3xl font-semibold tracking-tight text-white">{{ money($dashboard['portfolioValue'] ?? 0) }}</p>
                    <p class="mt-2 text-xs text-slate-400">Across connected accounts</p>
                </div>
                <div class="rounded-2xl border border-slate-800 bg-slate-900 p-5 shadow-lg">
                    <p class="text-sm text-slate-400">Connected accounts</p>
                    <p class="mt-3 text-3xl font-semibold text-white">{{ $dashboard['accountCount'] ?? 0 }}</p>
                    <a class="mt-2 inline-block text-xs text-blue-300 hover:underline" href="{{ route('accounts.index') }}">Manage accounts →</a>
                </div>
                <div class="rounded-2xl border border-slate-800 bg-slate-900 p-5 shadow-lg">
                    <p class="text-sm text-slate-400">Items to review</p>
                    <p class="mt-3 text-3xl font-semibold text-white">{{ $dashboardFindings->count() }}</p>
                    <p class="mt-2 text-xs text-slate-400">Open findings shown in this review</p>
                </div>
            </section>

            @include('review.summary', ['review' => $dashboard, 'isOnboarding' => false, 'hideScoreDial' => true, 'compactDashboard' => true])
        </div>
    </div>
</x-app-layout>
