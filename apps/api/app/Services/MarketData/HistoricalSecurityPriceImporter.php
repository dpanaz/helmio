<?php

namespace App\Services\MarketData;

use App\Models\Security;
use App\Services\Analytics\Performance\HistoricalPriceService;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;

class HistoricalSecurityPriceImporter
{
    public function __construct(
        private readonly TwelveDataMarketDataService $marketData,
        private readonly HistoricalPriceService $historicalPriceService,
    ) {
    }

    public function import(
        Security $security,
        CarbonInterface $startDate,
        CarbonInterface $endDate,
    ): array {
        $symbol = trim(
            (string) $security->symbol,
        );

        if ($symbol === '') {
            return [
                'security_id' =>
                    $security->id,

                'symbol' =>
                    null,

                'imported' =>
                    0,

                'status' =>
                    'skipped',

                'reason' =>
                    'Security has no symbol.',

                'network' =>
                    false,
            ];
        }

        /*
         * Money-market/cash-equivalent positions do not need
         * equity-style market-price history for portfolio valuation.
         */
        if (
            in_array(
                $security->security_type,
                [
                    'cash',
                ],
                true,
            )
        ) {
            return [
                'security_id' =>
                    $security->id,

                'symbol' =>
                    $symbol,

                'imported' =>
                    0,

                'status' =>
                    'skipped',

                'reason' =>
                    'Cash-equivalent security.',

                'network' =>
                    false,
            ];
        }

        // A rate-limited analytics run restarts its backfill on the next
        // queue attempt. Keep completed securities from consuming credits again.
        $completedKey = $this->completedCacheKey(
            $security,
            $symbol,
            $startDate,
            $endDate,
        );

        if (Cache::get($completedKey)) {
            return [
                'security_id' => $security->id,
                'symbol' => $symbol,
                'imported' => 0,
                'status' => 'complete',
                'network' => false,
            ];
        }

        try {
            $prices = $this->marketData->historicalDailyPrices(
                symbol: $symbol,
                startDate: $startDate,
                endDate: $endDate,
            );
        } catch (TwelveDataInvalidSymbol) {
            return [
                'security_id' => $security->id,
                'symbol' => $symbol,
                'imported' => 0,
                'status' => 'skipped_invalid_symbol',
                'reason' => 'Market-data provider did not recognize this security identifier.',
                'network' => true,
            ];
        }

        foreach ($prices as $price) {
            $this->historicalPriceService
                ->store(
                    security:
                        $security,

                    date:
                        now()
                            ->parse(
                                $price['date'],
                            ),

                    closePrice:
                        $price['close'],

                    adjustedClosePrice:
                        $price['close'],

                    openPrice:
                        $price['open'],

                    highPrice:
                        $price['high'],

                    lowPrice:
                        $price['low'],

                    volume:
                        $price['volume'],

                    currency:
                        'USD',

                    source:
                        'twelve_data',

                    metadata: [
                        'symbol' =>
                            $symbol,

                        'provider' =>
                            'twelve_data',
                    ],
                );
        }

        // Daily-credit pauses can span midnight UTC. Keep completed imports
        // across those retries so the next day's credits advance the run.
        Cache::put($completedKey, true, now()->addDays(7));

        return [
            'security_id' =>
                $security->id,

            'symbol' =>
                $symbol,

            'imported' =>
                $prices->count(),

            'status' =>
                'complete',

            'network' =>
                true,
        ];
    }

    public function requiresNetworkFetch(
        Security $security,
        CarbonInterface $startDate,
        CarbonInterface $endDate,
    ): bool {
        $symbol = trim((string) $security->symbol);

        if (
            $symbol === ''
            || in_array($security->security_type, ['cash'], true)
        ) {
            return false;
        }

        return ! Cache::get($this->completedCacheKey(
            $security,
            $symbol,
            $startDate,
            $endDate,
        ));
    }

    private function completedCacheKey(
        Security $security,
        string $symbol,
        CarbonInterface $startDate,
        CarbonInterface $endDate,
    ): string {
        return sprintf(
            'twelve-data:imported:%d:%s:%s:%s',
            $security->id,
            hash('sha256', $symbol),
            $startDate->toDateString(),
            $endDate->toDateString(),
        );
    }
}
