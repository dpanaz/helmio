<section class="rounded-3xl border border-amber-500/30 bg-slate-900 p-6 sm:p-8">
    <h3 class="text-lg font-semibold text-white">Securities missing historical prices</h3>
    <p class="mt-2 text-sm leading-6 text-slate-400">
        Performance stays blocked while any invested holding has no price on or before a day it was held.
        This review window is {{ \Illuminate\Support\Carbon::parse($missingPrices['window_start'])->format('M j, Y') }}
        through {{ \Illuminate\Support\Carbon::parse($missingPrices['window_end'])->format('M j, Y') }}.
        Backfill these symbols, then regenerate the portfolio valuations.
    </p>

    @if ($missingPrices['securities'] === [])
        <p class="mt-4 text-sm text-slate-300">Every invested holding has a stored price at or before the start of this window.</p>
    @else
        <ul class="mt-4 space-y-3">
            @foreach ($missingPrices['securities'] as $security)
                <li class="rounded-2xl border border-slate-800 bg-slate-950 px-4 py-3">
                    <p class="font-medium text-white">
                        {{ $security['symbol'] !== '' ? $security['symbol'] : 'No symbol' }}
                        <span class="font-normal text-slate-400">· {{ $security['name'] }}</span>
                    </p>
                    <p class="mt-1 text-sm leading-6 text-slate-400">
                        {{ $security['detail'] }}
                        {{ $security['holding_count'] }} {{ $security['holding_count'] === 1 ? 'holding' : 'holdings' }}.
                        {{ str($security['security_type'])->replace('_', ' ')->title() }}.
                    </p>
                </li>
            @endforeach
        </ul>
    @endif
</section>
