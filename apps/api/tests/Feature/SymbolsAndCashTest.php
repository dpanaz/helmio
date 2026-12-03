<?php

namespace Tests\Feature;

use App\Models\Holding;
use App\Models\InvestmentTransaction;
use App\Models\PortfolioValuation;
use App\Models\Security;
use App\Models\User;
use App\Services\Analytics\Cash\CashDragAnalyticsService;
use App\Services\Analytics\Trading\RoundTripTradeDetector;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SymbolsAndCashTest extends TestCase
{
    use RefreshDatabase;

    public function test_current_cash_does_not_include_mutual_funds_stored_as_cash(): void
    {
        $user = User::factory()->create();
        $account = $user->investmentAccounts()->create([
            'name' => 'Brokerage',
            'account_type' => 'brokerage',
            'currency' => 'USD',
            'cash_value' => 25000,
            'current_value' => 110530282,
        ]);
        $fund = Security::query()->create([
            'symbol' => '922908728',
            'name' => 'Vanguard Total Stock Market',
            'security_type' => 'cash',
        ]);
        Holding::query()->create([
            'investment_account_id' => $account->id,
            'security_id' => $fund->id,
            'quantity' => 100,
            'market_value' => 40500000,
            'as_of_date' => now()->toDateString(),
        ]);
        PortfolioValuation::query()->create([
            'user_id' => $user->id,
            'investment_account_id' => null,
            'valuation_date' => '2026-01-01',
            'market_value' => 70000000,
            'cash_value' => 2000000,
            'source' => 'generated',
        ]);
        PortfolioValuation::query()->create([
            'user_id' => $user->id,
            'investment_account_id' => null,
            'valuation_date' => '2026-12-01',
            'market_value' => 70000000,
            'cash_value' => 40530282,
            'source' => 'generated',
        ]);

        $result = app(CashDragAnalyticsService::class)->analyze(
            user: $user,
            startDate: Carbon::parse('2026-01-01'),
            endDate: Carbon::parse('2026-12-02'),
            benchmark: null,
            targetCashPercent: 0.05,
        );

        $this->assertEquals(25000, $result['allocation']['metrics']['current_cash']);
        $this->assertLessThan(0.01, $result['allocation']['metrics']['current_cash_percent']);
        $this->assertLessThanOrEqual(1, $result['allocation']['metrics']['current_cash_percent']);
    }

    public function test_current_cash_percent_cannot_exceed_the_portfolio(): void
    {
        $user = User::factory()->create();
        $account = $user->investmentAccounts()->create([
            'name' => 'Brokerage',
            'account_type' => 'brokerage',
            'currency' => 'USD',
            'cash_value' => 155201941,
            'current_value' => 6459316.76,
        ]);
        $fund = Security::query()->create([
            'symbol' => 'FXAIX',
            'name' => 'Fidelity 500 Index',
            'security_type' => 'cash',
        ]);
        Holding::query()->create([
            'investment_account_id' => $account->id,
            'security_id' => $fund->id,
            'quantity' => 100,
            'market_value' => 155201941,
            'as_of_date' => now()->toDateString(),
        ]);
        PortfolioValuation::query()->create([
            'user_id' => $user->id,
            'investment_account_id' => null,
            'valuation_date' => '2026-12-01',
            'market_value' => 70000000,
            'cash_value' => 40530282,
            'source' => 'generated',
        ]);

        $result = app(CashDragAnalyticsService::class)->analyze(
            user: $user,
            startDate: Carbon::parse('2026-01-01'),
            endDate: Carbon::parse('2026-12-02'),
            benchmark: null,
            targetCashPercent: 0.05,
        );

        $this->assertSame(0.0, $result['allocation']['metrics']['current_cash']);
        $this->assertSame(0.0, $result['allocation']['metrics']['current_cash_percent']);
    }

    public function test_round_trips_show_the_fund_name_instead_of_a_cusip(): void
    {
        $user = User::factory()->create();
        $account = $user->investmentAccounts()->create([
            'name' => 'Brokerage',
            'account_type' => 'brokerage',
            'currency' => 'USD',
        ]);
        $security = Security::query()->create([
            'symbol' => '922908728',
            'name' => 'Vanguard Total Stock Market',
            'security_type' => 'mutual_fund',
        ]);
        foreach ([['buy', '2026-01-01', -1000], ['sell', '2026-06-01', 1100]] as [$type, $date, $amount]) {
            InvestmentTransaction::query()->create([
                'investment_account_id' => $account->id,
                'security_id' => $security->id,
                'transaction_type' => $type,
                'transaction_date' => $date,
                'quantity' => 10,
                'price' => 100,
                'gross_amount' => abs($amount),
                'net_amount' => $amount,
            ]);
        }

        $transactions = InvestmentTransaction::query()->where('investment_account_id', $account->id)->get();
        $result = app(RoundTripTradeDetector::class)->analyze($transactions);

        $this->assertSame('Vanguard Total Stock Market', $result['round_trips'][0]['security_symbol']);
    }
}
