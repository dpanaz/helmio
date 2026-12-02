<?php

namespace Tests\Feature;

use App\Models\InvestmentTransaction;
use App\Models\PortfolioValuation;
use App\Models\Security;
use App\Models\SecurityPrice;
use App\Models\User;
use App\Services\Analytics\Performance\PortfolioValuationGenerator;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PortfolioValuationBatchTest extends TestCase
{
    use RefreshDatabase;

    public function test_weekday_history_matches_the_single_day_result_without_a_query_per_day(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-06-20'));

        $user = User::factory()->create();
        $account = $user->investmentAccounts()->create([
            'name' => 'Brokerage',
            'account_type' => 'individual',
            'currency' => 'USD',
            'current_value' => 150,
            'cash_value' => 0,
        ]);
        $security = Security::query()->create([
            'symbol' => 'HELM',
            'name' => 'Helmio Test',
            'security_type' => 'stock',
            'currency' => 'USD',
        ]);
        $account->holdings()->create([
            'security_id' => $security->id,
            'quantity' => 10,
            'price' => 25,
            'market_value' => 250,
            'as_of_date' => '2026-06-20',
        ]);
        SecurityPrice::query()->create([
            'security_id' => $security->id,
            'price_date' => '2026-06-01',
            'close_price' => 25,
            'adjusted_close_price' => 25,
            'currency' => 'USD',
            'source' => 'test',
        ]);
        InvestmentTransaction::query()->create([
            'investment_account_id' => $account->id,
            'security_id' => $security->id,
            'transaction_type' => 'buy',
            'transaction_date' => '2026-06-20',
            'quantity' => 4,
            'price' => 25,
            'net_amount' => -100,
        ]);

        $generator = app(PortfolioValuationGenerator::class);
        $day = CarbonImmutable::parse('2026-06-08');
        $single = $generator->generateForUser($user, $day);

        $this->assertSame(150.0, $single['account_valuations'][0]['market_value']);

        PortfolioValuation::query()->delete();

        DB::flushQueryLog();
        DB::enableQueryLog();

        $batch = $generator->generateForUserBetween(
            $user,
            CarbonImmutable::parse('2026-06-08'),
            CarbonImmutable::parse('2026-06-14'),
        );

        $queryCount = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame([], $batch['valuation_errors']);
        $this->assertSame(5, $batch['valuation_count']);
        $this->assertLessThan(
            45,
            $queryCount,
            'Valuation history regressed into a per-day query loop.',
        );
        $this->assertSame(
            10,
            PortfolioValuation::query()->count(),
        );
        $this->assertEquals(
            150.0,
            (float) PortfolioValuation::query()
                ->where('investment_account_id', $account->id)
                ->whereDate('valuation_date', '2026-06-12')
                ->value('market_value'),
        );
        $this->assertNull(
            PortfolioValuation::query()
                ->whereDate('valuation_date', '2026-06-13')
                ->first(),
        );
    }
}
