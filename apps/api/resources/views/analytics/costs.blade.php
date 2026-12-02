<x-app-layout>
    <x-slot name="header">
        <div>
            <p class="text-sm font-medium text-blue-400">What you pay</p>
            <h2 class="mt-1 text-2xl font-semibold text-white">Portfolio cost</h2>
            <p class="mt-2 max-w-2xl text-sm text-slate-400">
                One number for the year, then a short split. The comparison and account detail stay available below.
            </p>
        </div>
    </x-slot>

    @php
        $portfolioValue = (float) data_get($analytics, 'portfolio_value', 0);
        $annualCost = data_get($analytics, 'total_annual_cost');
        $costRate = data_get($analytics, 'all_in_cost_rate');
        $costPercent = is_numeric($costRate) ? round((float) $costRate * 100, 2) : null;

        $parts = [
            ['label' => 'Advice', 'amount' => data_get($analytics, 'advisory_fees')],
            ['label' => 'Fund expenses', 'amount' => data_get($analytics, 'fund_expenses')],
            ['label' => 'Account fees', 'amount' => data_get($analytics, 'account_fees')],
            ['label' => 'Trading costs', 'amount' => data_get($analytics, 'transaction_fees')],
        ];

        $warnings = collect(data_get($analytics, 'data_warnings', []))->filter(fn ($warning) => is_string($warning));

        $benchmarkName = data_get($costPerformance, 'benchmark.name', $benchmark?->name);
        $portfolioReturn = data_get($costPerformance, 'portfolio.annualized_return', data_get($costPerformance, 'portfolio.return'));
        $benchmarkReturn = data_get($costPerformance, 'benchmark.annualized_return', data_get($costPerformance, 'benchmark.return'));
        $comparisonReady = is_numeric($portfolioReturn) && is_numeric($benchmarkReturn);
    @endphp

    <div class="bg-slate-950 py-8 sm:py-10">
        <div class="mx-auto max-w-3xl space-y-6 px-4 sm:px-6 lg:px-8">
            <section class="rounded-3xl border border-slate-800 bg-slate-900 p-6 shadow-lg sm:p-8">
                <p class="text-sm text-slate-400">Estimated cost this year</p>
                <p class="mt-3 text-4xl font-semibold tracking-tight text-white sm:text-5xl">
                    {{ is_numeric($annualCost) ? money($annualCost) : '—' }}
                    @if ($costPercent !== null)
                        <span class="text-2xl font-medium text-slate-300">· {{ number_format($costPercent, 2) }}%</span>
                    @endif
                </p>
                <p class="mt-3 text-sm leading-6 text-slate-400">
                    @if (is_numeric($annualCost) && $portfolioValue > 0 && $costPercent !== null)
                        About {{ money($annualCost) }} a year, or {{ number_format($costPercent, 2) }}% of the {{ money($portfolioValue) }} portfolio.
                    @elseif (is_numeric($annualCost))
                        About {{ money($annualCost) }} a year. A percent needs a portfolio value.
                    @else
                        Helmio does not have enough fee data to estimate an annual cost yet.
                    @endif
                </p>

                <ul class="mt-6 divide-y divide-slate-800 border-y border-slate-800">
                    @foreach ($parts as $part)
                        @if ((float) $part['amount'] > 0)
                            <li class="flex items-center justify-between py-3 text-sm">
                                <span class="text-slate-300">{{ $part['label'] }}</span>
                                <span class="font-medium tabular-nums text-white">{{ money($part['amount']) }}</span>
                            </li>
                        @endif
                    @endforeach
                    @if (collect($parts)->sum(fn ($part) => (float) $part['amount']) <= 0)
                        <li class="py-3 text-sm text-slate-400">No advice fees, fund expenses, account fees, or trading costs are recorded.</li>
                    @endif
                </ul>

                @foreach ($warnings as $warning)
                    <p class="mt-4 text-sm text-amber-300">{{ $warning }}</p>
                @endforeach
            </section>

            <details class="rounded-3xl border border-slate-800 bg-slate-900 p-6 sm:p-8">
                <summary class="cursor-pointer text-sm font-semibold text-blue-300">Account detail, comparison, and how this is calculated</summary>

                <div class="mt-6 space-y-6">
                    <form method="GET" action="{{ route('analytics.costs') }}" class="grid gap-4 sm:grid-cols-2">
                        <label class="block text-sm text-slate-400">
                            Start date
                            <input type="date" name="start_date" value="{{ $startDate }}" class="mt-2 w-full rounded-xl border-slate-700 bg-slate-950 text-sm text-slate-200">
                        </label>
                        <label class="block text-sm text-slate-400">
                            End date
                            <input type="date" name="end_date" value="{{ $endDate }}" class="mt-2 w-full rounded-xl border-slate-700 bg-slate-950 text-sm text-slate-200">
                        </label>
                        <label class="block text-sm text-slate-400 sm:col-span-2">
                            Comparison
                            <select name="benchmark_id" class="mt-2 w-full rounded-xl border-slate-700 bg-slate-950 text-sm text-slate-200">
                                @foreach ($benchmarks as $item)
                                    <option value="{{ $item->id }}" @selected((int) ($benchmark?->id ?? 0) === (int) $item->id)>
                                        {{ $item->name }}@if ($item->symbol) ({{ $item->symbol }})@endif
                                    </option>
                                @endforeach
                            </select>
                        </label>
                        <button type="submit" class="rounded-xl bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-500 sm:col-span-2">Update</button>
                    </form>

                    @if ($comparisonReady)
                        <p class="text-sm leading-6 text-slate-300">
                            Over this period the portfolio returned {{ number_format((float) $portfolioReturn * 100, 1) }}%.
                            {{ $benchmarkName ?: 'The comparison' }} returned {{ number_format((float) $benchmarkReturn * 100, 1) }}%.
                            @if ($usingRecommendedBenchmark)
                                Helmio chose that comparison from your investor profile.
                            @endif
                        </p>
                    @else
                        <p class="text-sm leading-6 text-slate-400">A return comparison needs more history than Helmio has for this period.</p>
                    @endif

                    <div class="overflow-x-auto">
                        <table class="min-w-full text-left text-sm">
                            <thead class="text-xs uppercase tracking-wide text-slate-500">
                                <tr>
                                    <th class="py-2 pr-4 font-medium">Account</th>
                                    <th class="py-2 pr-4 text-right font-medium">Value</th>
                                    <th class="py-2 text-right font-medium">Annual cost</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-800 text-slate-200">
                                @forelse (data_get($analytics, 'accounts', []) as $account)
                                    <tr>
                                        <td class="py-3 pr-4">
                                            {{ $account['account_name'] ?? 'Account' }}
                                            <span class="block text-xs text-slate-500">{{ $account['institution_name'] ?? '' }}</span>
                                        </td>
                                        <td class="py-3 pr-4 text-right tabular-nums">{{ money($account['portfolio_value'] ?? 0) }}</td>
                                        <td class="py-3 text-right tabular-nums">
                                            {{ money($account['total_cost'] ?? 0) }}
                                            @if (is_numeric($account['cost_rate'] ?? null))
                                                <span class="block text-xs text-slate-500">{{ number_format((float) $account['cost_rate'] * 100, 2) }}%</span>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="3" class="py-3 text-slate-400">No accounts are on file.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    <p class="text-xs leading-5 text-slate-500">
                        The annual cost adds advice fees, account fees, fund expense ratios, and trading fees Helmio has on file for the past year.
                        A missing advice fee is treated as unknown, not as zero, and is called out above when that happens.
                        The comparison is a description of what happened, not a promise about future results.
                    </p>
                </div>
            </details>

            <a href="{{ route('analytics.performance') }}" class="inline-block text-sm text-blue-300 hover:underline">View performance →</a>
        </div>
    </div>
</x-app-layout>
