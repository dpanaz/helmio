<?php

namespace App\Services\Analytics\Cash;

use App\Models\Holding;
use App\Models\User;
use App\Support\SweepCash;

class ReportedCash
{
    /**
     * Cash and the portfolio it belongs to, using the same accounts.
     *
     * A stored cash balance that is larger than the account is not cash.
     * That is how a percentage can land above 100%.
     *
     * @return array{cash: float, portfolio: float}
     */
    public function summary(User $user): array
    {
        $accounts = $user->investmentAccounts()->get();
        $cash = 0.0;
        $portfolio = 0.0;

        $sweepsByAccount = $accounts->isEmpty()
            ? collect()
            : Holding::query()
                ->whereIn('investment_account_id', $accounts->pluck('id'))
                ->where('quantity', '>', 0)
                ->with('security')
                ->get()
                ->filter(fn (Holding $holding): bool => SweepCash::countsAsPortfolioCash($holding->security))
                ->groupBy('investment_account_id');

        foreach ($accounts as $account) {
            $value = max(0, (float) $account->current_value);
            $reported = max(0, (float) $account->cash_value);
            $accountCash = $value > 0 && $reported < $value ? $reported : 0.0;

            $sweeps = (float) ($sweepsByAccount->get($account->id) ?? collect())->sum(
                function (Holding $holding): float {
                    $marketValue = $holding->market_value;
                    if ($marketValue !== null && (float) $marketValue > 0) {
                        return (float) $marketValue;
                    }

                    $price = $holding->price;
                    if ($price !== null) {
                        return (float) $holding->quantity * (float) $price;
                    }

                    return 0.0;
                },
            );

            if ($value > 0) {
                $accountCash = min($value, $accountCash + $sweeps);
                $portfolio += $value;
            } else {
                $accountCash += $sweeps;
            }

            $cash += $accountCash;
        }

        return [
            'cash' => round($cash, 2),
            'portfolio' => round($portfolio, 2),
        ];
    }

    public function forUser(User $user): float
    {
        return $this->summary($user)['cash'];
    }
}
