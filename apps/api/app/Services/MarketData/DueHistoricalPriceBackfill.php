<?php

namespace App\Services\MarketData;

use App\Models\Holding;
use App\Models\InvestmentAccount;
use App\Models\InvestmentTransaction;
use App\Models\Security;
use App\Models\SecurityPrice;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class DueHistoricalPriceBackfill
{
    public function __construct(
        private readonly HistoricalSecurityPriceImporter $importer,
    ) {
    }

    /**
     * Import historical prices for invested holdings that do not cover the
     * review window. Network calls stop at $limit so a daily run stays
     * inside the market-data credit cap and continues the next day.
     *
     * @return array{
     *     imported: int,
     *     skipped: int,
     *     remaining: int,
     *     stopped_for_credits: bool
     * }
     */
    public function run(int $limit = 15): array
    {
        $limit = max(1, $limit);
        $imported = 0;
        $skipped = 0;
        $remaining = 0;
        $stoppedForCredits = false;

        $users = User::query()
            ->whereHas('investmentAccounts')
            ->orderBy('id')
            ->get();

        foreach ($users as $user) {
            [$start, $end] = $this->window($user);
            $due = $this->dueSecurities($user, $start, $end);

            foreach ($due as $security) {
                if ($imported >= $limit) {
                    $remaining++;

                    continue;
                }

                try {
                    $result = $this->importer->import($security, $start, $end);
                } catch (TwelveDataRateLimited) {
                    $stoppedForCredits = true;
                    $remaining += $due->count() - $imported - $skipped;

                    break 2;
                }

                if (($result['network'] ?? false) === true) {
                    $imported++;
                } else {
                    $skipped++;
                }
            }
        }

        return [
            'imported' => $imported,
            'skipped' => $skipped,
            'remaining' => $remaining,
            'stopped_for_credits' => $stoppedForCredits,
        ];
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function window(User $user): array
    {
        $end = CarbonImmutable::today();
        $oneYearAgo = $end->subYear();
        $accountIds = InvestmentAccount::query()
            ->where('user_id', $user->id)
            ->pluck('id');
        $earliest = $accountIds->isEmpty()
            ? null
            : InvestmentTransaction::query()
                ->whereIn('investment_account_id', $accountIds)
                ->min('transaction_date');
        $start = $earliest
            ? max($oneYearAgo, CarbonImmutable::parse($earliest)->startOfDay())
            : $oneYearAgo;

        return [$start, $end];
    }

    /**
     * @return Collection<int, Security>
     */
    private function dueSecurities(User $user, CarbonImmutable $start, CarbonImmutable $end): Collection
    {
        $holdings = Holding::query()
            ->currentSnapshot()
            ->where('quantity', '>', 0)
            ->whereNotNull('security_id')
            ->whereHas('investmentAccount', fn ($query) => $query->where('user_id', $user->id))
            ->with('security')
            ->get();

        $securities = Holding::canonical($holdings)
            ->map(fn (Holding $holding): ?Security => $holding->security)
            ->filter(function (?Security $security): bool {
                if ($security === null) {
                    return false;
                }

                if (strtolower((string) $security->security_type) === 'cash') {
                    return false;
                }

                return trim((string) $security->symbol) !== '';
            })
            ->unique('id')
            ->values();

        if ($securities->isEmpty()) {
            return collect();
        }

        $stats = SecurityPrice::query()
            ->whereIn('security_id', $securities->pluck('id'))
            ->selectRaw('security_id, MIN(price_date) as first_price_date, MAX(price_date) as last_price_date')
            ->groupBy('security_id')
            ->get()
            ->keyBy('security_id');

        $recentEnough = $end->subDays(5);

        return $securities
            ->filter(function (Security $security) use ($stats, $start, $recentEnough): bool {
                $row = $stats->get($security->id);
                if ($row === null || $row->first_price_date === null) {
                    return true;
                }

                $first = CarbonImmutable::parse($row->first_price_date)->startOfDay();
                $last = CarbonImmutable::parse($row->last_price_date)->startOfDay();

                return $first->gt($start) || $last->lt($recentEnough);
            })
            ->sortBy(fn (Security $security): string => strtoupper((string) $security->symbol))
            ->values();
    }
}
