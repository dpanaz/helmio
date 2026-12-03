<?php

namespace App\Services\MarketData;

use App\Models\InvestmentAccount;
use App\Models\InvestmentTransaction;
use App\Models\Security;
use App\Models\SecurityPrice;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class MissingHistoricalPriceReport
{
    /**
     * Invested holdings whose stored prices do not cover the review window.
     *
     * A past day is priced from the latest close on or before that day. A
     * security with no price, or whose first price is after the window
     * starts, is what the performance score counts as missing.
     *
     * @return array{
     *     window_start: string,
     *     window_end: string,
     *     securities: list<array{
     *         security_id: int,
     *         symbol: string,
     *         name: string,
     *         security_type: string,
     *         holding_count: int,
     *         price_count: int,
     *         first_price_date: ?string,
     *         reason: string,
     *         detail: string
     *     }>
     * }
     */
    public function forUser(User $user): array
    {
        $end = CarbonImmutable::today();
        $oneYearAgo = $end->subYear();

        $accountIds = InvestmentAccount::query()
            ->where('user_id', $user->id)
            ->pluck('id');

        $earliestTransaction = $accountIds->isEmpty()
            ? null
            : InvestmentTransaction::query()
                ->whereIn('investment_account_id', $accountIds)
                ->min('transaction_date');

        $start = $earliestTransaction
            ? max($oneYearAgo, CarbonImmutable::parse($earliestTransaction)->startOfDay())
            : $oneYearAgo;

        $securities = Security::query()
            ->whereRaw("LOWER(security_type) != 'cash'")
            ->whereHas('holdings', function ($query) use ($user): void {
                $query->where('quantity', '>', 0)
                    ->whereHas('investmentAccount', fn ($accounts) => $accounts->where('user_id', $user->id));
            })
            ->withCount([
                'holdings as holding_count' => function ($query) use ($user): void {
                    $query->where('quantity', '>', 0)
                        ->whereHas('investmentAccount', fn ($accounts) => $accounts->where('user_id', $user->id));
                },
            ])
            ->orderBy('symbol')
            ->get();

        $priceStats = $this->priceStats($securities->pluck('id'));

        $rows = [];

        foreach ($securities as $security) {
            $stats = $priceStats->get($security->id);
            $priceCount = (int) ($stats->price_count ?? 0);
            $firstPrice = $stats->first_price_date ?? null;
            $symbol = trim((string) $security->symbol);
            $firstPriceOn = filled($firstPrice)
                ? CarbonImmutable::parse($firstPrice)->startOfDay()
                : null;

            if ($priceCount > 0 && $firstPriceOn !== null && $firstPriceOn->lte($start)) {
                continue;
            }

            if ($symbol === '' && $priceCount === 0) {
                $reason = 'no_symbol';
                $detail = 'No symbol is stored, so a price history request cannot be sent.';
            } elseif ($priceCount === 0) {
                $reason = 'no_prices';
                $detail = 'No historical prices are stored.';
            } else {
                $reason = 'starts_late';
                $detail = 'First stored price is '.$firstPriceOn->format('M j, Y').'. The review window starts '.$start->format('M j, Y').'.';
            }

            $rows[] = [
                'security_id' => $security->id,
                'symbol' => $symbol,
                'name' => (string) $security->name,
                'security_type' => (string) $security->security_type,
                'holding_count' => (int) $security->holding_count,
                'price_count' => $priceCount,
                'first_price_date' => $firstPriceOn?->toDateString(),
                'reason' => $reason,
                'detail' => $detail,
            ];
        }

        usort($rows, function (array $left, array $right): int {
            $order = ['no_symbol' => 0, 'no_prices' => 1, 'starts_late' => 2];

            return [$order[$left['reason']] ?? 9, $left['symbol']]
                <=> [$order[$right['reason']] ?? 9, $right['symbol']];
        });

        return [
            'window_start' => $start->toDateString(),
            'window_end' => $end->toDateString(),
            'securities' => array_values($rows),
        ];
    }

    /**
     * @param Collection<int, int|string> $securityIds
     * @return Collection<int|string, object>
     */
    private function priceStats(Collection $securityIds): Collection
    {
        if ($securityIds->isEmpty()) {
            return collect();
        }

        return SecurityPrice::query()
            ->whereIn('security_id', $securityIds)
            ->selectRaw('security_id, COUNT(*) as price_count, MIN(price_date) as first_price_date')
            ->groupBy('security_id')
            ->get()
            ->keyBy('security_id');
    }
}
