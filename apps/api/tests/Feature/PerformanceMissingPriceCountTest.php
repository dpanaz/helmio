<?php

namespace Tests\Feature;

use App\Models\PortfolioValuation;
use App\Models\User;
use App\Services\Analytics\Performance\PerformanceAnalyticsService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PerformanceMissingPriceCountTest extends TestCase
{
    use RefreshDatabase;

    public function test_missing_price_warning_counts_the_worst_day_not_every_day_combined(): void
    {
        $user = User::factory()->create();
        $account = $user->investmentAccounts()->create([
            'name' => 'Brokerage',
            'account_type' => 'brokerage',
            'currency' => 'USD',
        ]);

        foreach ([
            '2025-12-09' => 7,
            '2025-12-10' => 7,
            '2025-12-11' => 10,
        ] as $date => $missing) {
            PortfolioValuation::query()->create([
                'user_id' => $user->id,
                'investment_account_id' => null,
                'valuation_date' => $date,
                'market_value' => 100000,
                'cash_value' => 0,
                'source' => 'generated',
                'metadata' => [
                    'has_invested_positions' => true,
                    'missing_historical_price_count' => $missing,
                ],
            ]);
        }

        PortfolioValuation::query()->create([
            'user_id' => $user->id,
            'investment_account_id' => $account->id,
            'valuation_date' => '2025-12-11',
            'market_value' => 100000,
            'cash_value' => 0,
            'source' => 'generated',
            'metadata' => [
                'has_invested_positions' => true,
                'missing_historical_price_count' => 500,
            ],
        ]);

        $result = app(PerformanceAnalyticsService::class)->analyze(
            user: $user,
            startDate: Carbon::parse('2025-12-09'),
            endDate: Carbon::parse('2026-12-08'),
            benchmark: null,
        );

        $this->assertSame('insufficient_data', $result['status']);
        $this->assertSame(
            'Performance cannot be calculated because 10 holdings are missing a historical price on the worst day in this range. That gap appears on 3 valuation days. That adds up to 24 missing prices across those days, not 24 separate holdings. Backfill the missing price history and regenerate portfolio valuations.',
            $result['message'],
        );
        $this->assertStringNotContainsString('24 holding', $result['message']);
    }
}
