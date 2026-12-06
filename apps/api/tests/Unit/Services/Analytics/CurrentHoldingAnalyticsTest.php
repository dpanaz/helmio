<?php

namespace Tests\Unit\Services\Analytics;

use App\Models\Holding;
use App\Models\InvestmentAccount;
use App\Models\Security;
use App\Models\User;
use App\Services\Analytics\CostAnalyticsService;
use App\Services\Analytics\FundExpenseAnalyticsService;
use App\Services\Analytics\LookThroughDiversificationService;
use App\Services\Analytics\Tax\TaxAnalyticsService;
use App\Services\Billing\SubscriptionAccessService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Tests\TestCase;

class CurrentHoldingAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    public function test_canonical_keeps_the_latest_security_when_position_ids_change(): void
    {
        $user = User::factory()->create();
        $account = $this->account($user, 'Rollover IRA');
        $fund = $this->fund('VTI', 'Vanguard Total Stock Market ETF', 0.0003);

        $this->snapshot($account, $fund, 339992.40, '2026-11-01', null);
        $this->snapshot($account, $fund, 344741.32, '2026-12-04', 'vti-dec-04');
        $latest = $this->snapshot($account, $fund, 345167.02, '2026-12-06', 'vti-dec-06');

        $olderOnly = $this->fund('VXUS', 'Vanguard Total International Stock ETF', 0.0007);
        $this->snapshot($account, $olderOnly, 50000, '2026-11-01', 'vxus-old');

        $otherAccount = $this->account($user, 'Roth IRA');
        $otherLatest = $this->snapshot($otherAccount, $fund, 10000, '2026-12-01', 'roth-vti');
        $this->snapshot($otherAccount, $fund, 9000, '2026-11-01', 'roth-vti-old');

        $current = Holding::canonical(
            Holding::query()->with('security')->get(),
        );

        $this->assertEqualsCanonicalizing(
            [$latest->id, $otherLatest->id],
            $current->pluck('id')->all(),
        );
        $this->assertEquals(345167.02, (float) $current->firstWhere('id', $latest->id)->market_value);
    }

    public function test_same_day_duplicate_and_unlinked_rows_follow_the_security_key(): void
    {
        $older = new Holding([
            'investment_account_id' => 7,
            'security_id' => 3,
            'provider_position_id' => 'vti-a',
            'market_value' => 1,
            'as_of_date' => '2026-12-06',
        ]);
        $older->id = 10;
        $newer = new Holding([
            'investment_account_id' => 7,
            'security_id' => 3,
            'provider_position_id' => 'vti-b',
            'market_value' => 345167.02,
            'as_of_date' => '2026-12-06',
        ]);
        $newer->id = 11;
        $unlinked = new Holding([
            'investment_account_id' => 7,
            'security_id' => null,
            'provider_position_id' => null,
            'market_value' => 25,
            'as_of_date' => '2026-12-06',
        ]);
        $unlinked->id = 12;

        $current = Holding::canonical(collect([$older, $newer, $unlinked]));

        $this->assertEqualsCanonicalizing([11, 12], $current->pluck('id')->all());
    }

    public function test_undated_rows_of_the_same_security_stay_distinct(): void
    {
        $user = User::factory()->create();
        $account = $this->account($user, 'What if');
        $fund = $this->fund('VTI', 'Vanguard Total Stock Market ETF', 0.0003);

        $first = new Holding([
            'investment_account_id' => $account->id,
            'security_id' => $fund->id,
            'quantity' => 1,
            'market_value' => 100,
        ]);
        $first->id = 1;
        $second = new Holding([
            'investment_account_id' => $account->id,
            'security_id' => $fund->id,
            'quantity' => 2,
            'market_value' => 200,
        ]);
        $second->id = 2;

        $current = Holding::canonical(collect([$first, $second]));

        $this->assertCount(2, $current);
        $this->assertEquals(300, $current->sum('market_value'));
    }

    public function test_fund_cost_totals_use_one_current_holding_per_account(): void
    {
        [$accounts, $latestValue] = $this->household();

        $result = app(FundExpenseAnalyticsService::class)->calculate($accounts);

        $this->assertSame(3, $result['fund_count']);
        $this->assertSame(1, $result['missing_expense_ratio_count']);
        $this->assertEquals(375167.02, $result['total_fund_value']);
        $this->assertEquals(355167.02, $result['known_expense_value']);
        $this->assertEquals(106.55, $result['annual_expense_cost']);
        $this->assertEqualsWithDelta(
            106.55 / 355167.02,
            $result['weighted_expense_ratio'],
            0.000000001,
        );
        $this->assertEqualsWithDelta(
            355167.02 / 375167.02,
            $result['expense_data_coverage_rate'],
            0.000000001,
        );
        $this->assertEqualsWithDelta(
            $result['annual_expense_cost'],
            $result['known_expense_value'] * $result['weighted_expense_ratio'],
            0.02,
        );

        $rollover = collect($result['holdings'])
            ->first(
                fn (array $row): bool => $row['symbol'] === 'VTI'
                    && $row['account_name'] === 'Rollover IRA',
            );

        $this->assertEquals($latestValue, $rollover['market_value']);
        $this->assertEquals(103.55, $rollover['annual_expense_cost']);
        $this->assertSame(1, collect($result['holdings'])->where('symbol', 'VTI')->where('account_name', 'Rollover IRA')->count());
    }

    public function test_missing_comparison_candidates_leave_savings_empty(): void
    {
        [$accounts] = $this->household();

        $result = app(FundExpenseAnalyticsService::class)->calculate($accounts);

        $this->assertSame(0.0, $result['estimated_savings']);

        foreach ($result['holdings'] as $row) {
            $this->assertNull($row['best_estimated_savings']);
            $this->assertTrue($row['alternatives']->isEmpty());
        }
    }

    public function test_savings_are_calculated_from_the_current_value_once(): void
    {
        [$accounts, $latestValue] = $this->household(comparisonGroup: 'us-total-market');

        Security::query()->create([
            'symbol' => 'ITOT',
            'name' => 'iShares Core S&P Total US Stock Market ETF',
            'security_type' => 'etf',
            'expense_ratio' => 0.0002,
            'comparison_group' => 'us-total-market',
        ]);

        $result = app(FundExpenseAnalyticsService::class)->calculate($accounts);
        $rollover = collect($result['holdings'])
            ->first(
                fn (array $row): bool => $row['symbol'] === 'VTI'
                    && $row['account_name'] === 'Rollover IRA',
            );

        $expected = round($latestValue * (0.0003 - 0.0002), 2);

        $this->assertEquals($expected, $rollover['best_estimated_savings']);
        $this->assertSame(1, $rollover['alternatives']->count());

        $roth = collect($result['holdings'])
            ->first(
                fn (array $row): bool => $row['account_name'] === 'Roth IRA',
            );

        $this->assertEquals(
            round($expected + $roth['best_estimated_savings'], 2),
            $result['estimated_savings'],
        );
    }

    public function test_cost_analysis_fund_expenses_are_not_multiplied_by_snapshots(): void
    {
        [$accounts] = $this->household();

        $result = app(CostAnalyticsService::class)->calculate($accounts);

        $this->assertEquals(106.55, $result['fund_expenses']);
        $this->assertEquals(106.55, $result['total_annual_cost']);
    }

    public function test_fund_costs_page_lists_each_current_holding_once(): void
    {
        [, $latestValue, $user] = $this->household();
        $user->forceFill([
            'email_verified_at' => now(),
            'onboarding_completed_at' => now(),
        ])->save();

        $this->mock(SubscriptionAccessService::class, function ($mock): void {
            $mock->shouldReceive('hasPremiumAccess')->andReturn(true);
        });

        $this->withoutVite()
            ->actingAs($user)
            ->get(route('analytics.fund-expenses'))
            ->assertOk()
            ->assertSee('Fund assets analyzed')
            ->assertSee('$375,167.02')
            ->assertSee('$106.55')
            ->assertSee('94.7%')
            ->assertSee('$'.number_format($latestValue, 2))
            ->assertSee('Vanguard Total Stock Market ETF')
            ->assertDontSee('$339,992.40')
            ->assertDontSee('$344,826.46')
            ->assertDontSee('$50,000.00');
    }

    public function test_look_through_and_tax_use_the_same_current_holdings(): void
    {
        [$accounts, , $user] = $this->household();

        $lookThrough = app(LookThroughDiversificationService::class)->calculate($accounts);

        $this->assertEquals(376167.02, $lookThrough['metrics']['total_invested_value']);

        $tax = app(TaxAnalyticsService::class)->analyze(
            $user,
            Carbon::parse('2026-01-01'),
            Carbon::parse('2026-12-06'),
        );

        $this->assertSame(4, $tax['period']['holding_count']);
    }

    /**
     * @return array{0: Collection<int, InvestmentAccount>, 1: float, 2: User}
     */
    private function household(?string $comparisonGroup = null): array
    {
        $user = User::factory()->create();
        $rollover = $this->account($user, 'Rollover IRA');
        $roth = $this->account($user, 'Roth IRA');

        $vti = $this->fund(
            'VTI',
            'Vanguard Total Stock Market ETF',
            0.0003,
            $comparisonGroup,
        );
        $bond = $this->fund('VBTLX', 'Vanguard Total Bond Market Index', null);
        $sold = $this->fund('VXUS', 'Vanguard Total International Stock ETF', 0.0007);
        $stock = Security::query()->create([
            'symbol' => 'AAPL',
            'name' => 'Apple Inc.',
            'security_type' => 'stock',
        ]);

        $latestValue = 345167.02;
        foreach ([
            [339992.40, '2026-11-01', null],
            [340068.08, '2026-11-15', 'vti-nov-15'],
            [340465.40, '2026-11-20', 'vti-nov-20'],
            [341581.68, '2026-12-01', 'vti-dec-01'],
            [344741.32, '2026-12-04', 'vti-dec-04'],
            [344826.46, '2026-12-05', 'vti-dec-05'],
            [$latestValue, '2026-12-06', 'vti-dec-06'],
        ] as [$value, $date, $positionId]) {
            $this->snapshot($rollover, $vti, $value, $date, $positionId);
        }

        $this->snapshot($rollover, $bond, 20000, '2026-12-06', 'bond-current');
        $this->snapshot($rollover, $bond, 19800, '2026-11-01', 'bond-old');
        $this->snapshot($rollover, $sold, 50000, '2026-11-01', 'vxus-old');
        $this->snapshot($rollover, $stock, 1000, '2026-12-06', 'aapl-current');
        $this->snapshot($rollover, $stock, 900, '2026-11-01', 'aapl-old');
        $this->snapshot($roth, $vti, 10000, '2026-12-01', 'roth-vti');
        $this->snapshot($roth, $vti, 9000, '2026-11-01', 'roth-vti-old');

        $accounts = InvestmentAccount::query()
            ->where('user_id', $user->id)
            ->with('holdings.security')
            ->get();

        return [$accounts, $latestValue, $user];
    }

    private function account(User $user, string $name): InvestmentAccount
    {
        return $user->investmentAccounts()->create([
            'name' => $name,
            'account_type' => 'ira',
            'currency' => 'USD',
            'current_value' => 0,
            'cash_value' => 0,
        ]);
    }

    private function fund(
        string $symbol,
        string $name,
        ?float $expenseRatio,
        ?string $comparisonGroup = null,
    ): Security {
        return Security::query()->create([
            'symbol' => $symbol,
            'name' => $name,
            'security_type' => 'etf',
            'expense_ratio' => $expenseRatio,
            'comparison_group' => $comparisonGroup,
        ]);
    }

    private function snapshot(
        InvestmentAccount $account,
        Security $security,
        float $value,
        string $date,
        ?string $positionId,
    ): Holding {
        return Holding::query()->create([
            'investment_account_id' => $account->id,
            'security_id' => $security->id,
            'provider_position_id' => $positionId,
            'quantity' => 100,
            'market_value' => $value,
            'as_of_date' => $date,
        ]);
    }
}
