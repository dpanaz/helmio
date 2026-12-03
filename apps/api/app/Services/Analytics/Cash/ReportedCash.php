<?php

namespace App\Services\Analytics\Cash;

use App\Models\Holding;
use App\Models\User;
use App\Services\Dashboard\DiversificationOverview;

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
        $accounts = $user->investmentAccounts()->with('holdings.security')->get();

        foreach ($accounts as $account) {
            $account->setRelation(
                'holdings',
                Holding::canonical($account->holdings),
            );
        }

        $overview = app(DiversificationOverview::class)->fromAccounts($accounts);
        $portfolio = max(0, (float) ($overview['total'] ?? 0));
        $cash = (float) (collect($overview['mix'] ?? [])->firstWhere('label', 'Cash')['value'] ?? 0);

        if ($portfolio > 0) {
            $cash = min($cash, $portfolio);
        } else {
            $cash = 0;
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
