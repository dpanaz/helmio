@php
    $allocationChart = app(\App\Services\Dashboard\AllocationDonut::class)->fromMix(
        $diversificationOverview['mix'] ?? [],
        $diversificationOverview['holding_count'] ?? null,
    );
    $allocationTips = collect($allocationChart['slices'])->map(fn (array $slice): array => [
        'label' => $slice['label'],
        'detail' => $slice['detail'],
        'color' => $slice['color'],
    ])->values();
@endphp

@if (($diversificationOverview['available'] ?? false) && ! $allocationChart['empty'])
    <p class="mt-4 text-sm leading-6 text-slate-200">{{ $diversificationOverview['takeaway'] }}</p>
    <div
        class="mt-6 grid gap-6 lg:grid-cols-[15rem_minmax(0,1fr)] lg:items-start lg:gap-10"
        x-data="{ active: null, slices: @js($allocationTips) }"
        @mouseleave="active = null"
    >
        <div class="mx-auto w-56 sm:w-60">
            <div class="relative h-56 w-56 sm:h-60 sm:w-60">
            <div aria-hidden="true" class="absolute inset-8 rounded-full opacity-25 blur-2xl" style="background: {{ $allocationChart['slices'][0]['color'] }}"></div>
            <svg
                viewBox="0 0 200 200"
                class="helmio-allocation-donut relative h-full w-full"
                data-testid="allocation-donut"
                aria-hidden="true"
            >
                <circle cx="100" cy="100" r="71" fill="none" stroke="#25364e" stroke-width="30" />
                @foreach ($allocationChart['slices'] as $index => $slice)
                    <path
                        d="{{ $slice['path'] }}"
                        fill="{{ $slice['color'] }}"
                        fill-rule="evenodd"
                        class="cursor-pointer"
                        style="transition: opacity 150ms ease"
                        :opacity="active === null || active === {{ $index }} ? 1 : 0.38"
                        @mouseenter="active = {{ $index }}"
                        @click="active = {{ $index }}"
                    />
                @endforeach
                <circle cx="100" cy="100" r="54" fill="#0f1b30" stroke="#ffffff" stroke-opacity=".08" />
            </svg>
            <div class="pointer-events-none absolute inset-0 flex items-center justify-center">
                <div class="px-6 text-center">
                    <p class="text-[10px] font-semibold uppercase tracking-[0.16em] text-slate-400">Top weight</p>
                    <p class="mt-1 text-4xl font-bold tabular-nums tracking-tight text-white">{{ $allocationChart['center']['value'] }}</p>
                    <p class="mx-auto mt-1 max-w-[8rem] truncate text-xs font-medium text-slate-300" title="{{ $allocationChart['center']['caption'] }}">{{ $allocationChart['center']['caption'] }}</p>
                    @if ($allocationChart['center']['detail'] !== '')
                        <p class="mt-1 text-[11px] text-slate-400">{{ $allocationChart['center']['detail'] }}</p>
                    @endif
                </div>
            </div>
            </div>
            <div
                x-show="active !== null"
                x-cloak
                role="tooltip"
                class="mt-3 rounded-xl border border-slate-700 bg-[#0b1220] px-3 py-2 text-center shadow-xl"
            >
                <p class="text-sm font-semibold text-white" x-text="slices[active] ? slices[active].label : ''"></p>
                <p class="mt-0.5 text-xs tabular-nums text-slate-300" x-text="slices[active] ? slices[active].detail : ''"></p>
            </div>
        </div>

        <div class="min-w-0 lg:max-w-xs">
            <p id="allocation-mix-label" class="text-xs font-semibold uppercase tracking-[0.14em] text-slate-500">Asset mix, including cash</p>
            <p class="sr-only">{{ $allocationChart['summary'] }}</p>
            <ul class="mt-3 space-y-1" aria-labelledby="allocation-mix-label">
                @foreach ($allocationChart['slices'] as $index => $slice)
                    <li>
                        <button
                            type="button"
                            class="flex w-full items-center justify-between gap-3 rounded-xl px-2 py-2 text-left text-sm text-slate-200 hover:bg-slate-800/80"
                            :class="active === {{ $index }} ? 'bg-slate-800/80' : ''"
                            @mouseenter="active = {{ $index }}"
                            @focus="active = {{ $index }}"
                            @click="active = {{ $index }}"
                        >
                            <span class="flex min-w-0 items-center gap-2">
                                <span aria-hidden="true" class="h-2.5 w-2.5 shrink-0 rounded-full" style="background: {{ $slice['color'] }}"></span>
                                <span class="truncate">{{ $slice['label'] }}</span>
                            </span>
                            <span class="shrink-0 tabular-nums text-slate-300">{{ $slice['percent_label'] }}</span>
                        </button>
                    </li>
                @endforeach
            </ul>
        </div>
    </div>

    <div class="mt-8 grid gap-6 border-t border-slate-800 pt-6 sm:grid-cols-2">
        <div>
            <p class="text-xs font-semibold uppercase tracking-[0.14em] text-slate-500">Largest positions</p>
            <p class="mt-1 text-xs text-slate-500">Share of the whole account, including cash.</p>
            <ul class="mt-3 space-y-2 text-sm text-slate-200">
                @foreach ($diversificationOverview['concentrations'] ?? [] as $position)
                    <li class="flex justify-between gap-3">
                        <span class="truncate">{{ $position['name'] }}</span>
                        <span class="tabular-nums text-slate-400">{{ round(($position['weight'] ?? 0) * 100) }}%</span>
                    </li>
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
    <div class="mt-6 flex flex-col items-center gap-5 sm:flex-row sm:items-center">
        <div class="relative h-40 w-40 shrink-0">
            <svg viewBox="0 0 200 200" class="h-full w-full" data-testid="allocation-donut-empty" role="img" aria-label="{{ $allocationChart['summary'] }}">
                <circle cx="100" cy="100" r="71" fill="none" stroke="#25364e" stroke-width="30" stroke-dasharray="3 7" />
                <circle cx="100" cy="100" r="54" fill="#0f1b30" stroke="#ffffff" stroke-opacity=".08" />
            </svg>
            <div class="pointer-events-none absolute inset-0 flex flex-col items-center justify-center text-center">
                <span class="text-3xl font-semibold text-slate-500">{{ $allocationChart['center']['value'] }}</span>
                <span class="mt-1 text-[10px] font-semibold uppercase tracking-[0.16em] text-slate-500">{{ $allocationChart['center']['caption'] }}</span>
            </div>
        </div>
        <div class="min-w-0 text-center sm:text-left">
            <p class="text-sm leading-6 text-slate-400">{{ $diversificationOverview['takeaway'] ?? 'Diversification will appear after holdings are imported.' }}</p>
            <p class="sr-only">{{ $allocationChart['summary'] }}</p>
        </div>
    </div>
@endif
