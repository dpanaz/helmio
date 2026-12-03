<?php

namespace App\Services\Analytics\Cash;

use App\Models\Holding;
use App\Models\User;
use App\Support\SweepCash;

class ReportedCash
{
    /**
     * Cash a customer would recognize: the brokerage cash balance plus
     * money-market sweeps. Mutual funds SnapTrade marks cash-equivalent
     * stay in the invested portfolio.
     */
    public function forUser(User $user): float
    {
        $accounts = $user->investmentAccounts()->get();
        $brokerCash = (float) $accounts->sum(
            fn ($account): float => (float) $account->cash_value,
        );

        $accountIds = $accounts->pluck('id');
        if ($accountIds->isEmpty()) {
            return round($brokerCash, 2);
        }

        $sweepCash = Holding::query()
            ->whereIn('investment_account_id', $accountIds)
            ->where('quantity', '>', 0)
            ->with('security')
            ->get()
            ->filter(fn (Holding $holding): bool => SweepCash::countsAsPortfolioCash($holding->security))
            ->sum(function (Holding $holding): float {
                $marketValue = $holding->market_value;
                if ($marketValue !== null && (float) $marketValue > 0) {
                    return (float) $marketValue;
                }

                $price = $holding->price;
                if ($price !== null) {
                    return (float) $holding->quantity * (float) $price;
                }

                return 0.0;
            });

        return round($brokerCash + $sweepCash, 2);
    }
}
