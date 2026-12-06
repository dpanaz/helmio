<?php

namespace Tests\Feature;

use App\Contracts\Brokerage\BrokerageProviderInterface;
use App\Data\Brokerage\BrokerageAccountData;
use App\Data\Brokerage\BrokeragePositionData;
use App\Models\AiInsightRun;
use App\Models\BrokerageConnection;
use App\Models\BrokerageProviderUser;
use App\Models\HelmScoreSnapshot;
use App\Models\Holding;
use App\Models\InvestmentAccount;
use App\Models\PortfolioAnalysisRun;
use App\Models\Security;
use App\Models\User;
use App\Services\Billing\SubscriptionAccessService;
use App\Services\Brokerage\BrokerageProviderManager;
use App\Services\Brokerage\BrokerageSyncService;
use App\Services\Dashboard\AdvisorQuestionSuggestions;
use App\Services\Dashboard\DiversificationOverview;
use App\Services\Dashboard\ReviewFailureExplainer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class DashboardHoldingsCostFeedbackTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Queue::fake();
        $this->mock(SubscriptionAccessService::class, function ($mock): void {
            $mock->shouldReceive('hasPremiumAccess')->andReturn(true);
        });
    }

    public function test_failed_review_links_to_a_plain_language_explanation(): void
    {
        $user = $this->customer();
        $account = $this->account($user, 'Fidelity IRA', 25000);
        $account->update(['last_synced_at' => now()->subDays(40)]);

        PortfolioAnalysisRun::query()->create([
            'user_id' => $user->id,
            'status' => 'failed',
            'current_step' => 'historical_prices',
            'started_at' => now()->subHour(),
            'failed_at' => now()->subMinutes(30),
            'error_message' => 'SQLSTATE[HY000]: timeout while reading historical_prices',
        ]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('The latest review could not finish')
            ->assertSee('See what happened and what you can do', false);

        $this->get(route('dashboard.review-status'))
            ->assertOk()
            ->assertSee('Gathering market history took too long')
            ->assertSee('Fidelity IRA data is stale')
            ->assertSee('Try the review again')
            ->assertDontSee('SQLSTATE');
    }

    public function test_category_cards_open_a_detail_page_and_history_chart_is_shown(): void
    {
        $user = $this->customer();
        $this->account($user, 'Brokerage', 10000);

        foreach ([62, 71] as $index => $score) {
            HelmScoreSnapshot::query()->create([
                'user_id' => $user->id,
                'overall_score' => $score,
                'data_completeness' => 0.8,
                'score_details' => [
                    'overall_score' => $score,
                    'overall_label' => 'Watch',
                    'categories' => [
                        'cost' => [
                            'score' => 58,
                            'label' => 'Concern',
                            'reasons' => ['Fund expenses are high relative to the portfolio.'],
                        ],
                        'diversification' => [
                            'score' => 80,
                            'label' => 'Strong',
                            'reasons' => ['Holdings are spread across several funds.'],
                        ],
                    ],
                ],
                'formula_version' => 'test',
                'calculated_for_date' => now()->subDays(1 - $index)->toDateString(),
            ]);
        }

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Helm Score over time')
            ->assertSee(route('dashboard.categories.show', 'cost'), false);

        $this->get(route('dashboard.categories.show', 'cost'))
            ->assertOk()
            ->assertSee('Fund expenses are high relative to the portfolio.')
            ->assertSee('Open the full cost analysis');

        $this->get(route('dashboard.categories.show', 'not-a-category'))
            ->assertNotFound();
    }

    public function test_dashboard_shows_diversification_and_advisor_questions(): void
    {
        $user = $this->customer();
        $account = $this->account($user, 'Taxable', 100000, 5000);
        $stock = $account->holdings()->make();
        $security = Security::query()->create([
            'symbol' => 'AAPL',
            'name' => 'Apple Inc.',
            'security_type' => 'stock',
            'asset_class' => 'US Equity',
            'sector' => 'Technology',
        ]);
        $account->holdings()->create([
            'security_id' => $security->id,
            'quantity' => 200,
            'price' => 200,
            'market_value' => 40000,
            'as_of_date' => now()->toDateString(),
        ]);
        $fund = Security::query()->create([
            'symbol' => 'VXUS',
            'name' => 'Vanguard Total International Stock ETF',
            'security_type' => 'etf',
            'asset_class' => 'International Equity',
            'sector' => 'Diversified',
        ]);
        $account->holdings()->create([
            'security_id' => $fund->id,
            'quantity' => 100,
            'price' => 60,
            'market_value' => 6000,
            'as_of_date' => now()->toDateString(),
        ]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Diversification at a glance')
            ->assertSee('The whole account by asset class, including cash.')
            ->assertSee('The full review lists each holding and leaves cash out.')
            ->assertSee('Asset mix, including cash')
            ->assertSee('Share of the whole account, including cash.')
            ->assertSee('data-testid="allocation-donut"', false)
            ->assertSee('Top weight')
            ->assertSee('78%')
            ->assertSee('Stocks and funds')
            ->assertSee('International')
            ->assertSee('2 holdings')
            ->assertDontSee('Us Equity')
            ->assertSee('Largest allocation is Stocks and funds at 78%')
            ->assertSee('Top 3 questions to ask your advisor')
            ->assertSee('AAPL is about')
            ->assertSee('Largest sector: Technology')
            ->assertSee(route('ask-helmio.create'), false);
    }

    public function test_diversification_page_repeats_the_dashboard_mix_and_labels_holdings(): void
    {
        $user = $this->customer();
        $account = $this->account($user, 'Taxable', 100000, 5000);
        $security = Security::query()->create([
            'symbol' => 'AAPL',
            'name' => 'Apple Inc.',
            'security_type' => 'stock',
            'asset_class' => 'US Equity',
            'sector' => 'Technology',
        ]);
        $account->holdings()->create([
            'security_id' => $security->id,
            'quantity' => 200,
            'price' => 200,
            'market_value' => 40000,
            'as_of_date' => now()->toDateString(),
        ]);

        $this->actingAs($user)
            ->get(route('analytics.diversification'))
            ->assertOk()
            ->assertSee('Same breakdown as the dashboard')
            ->assertSee('data-testid="allocation-donut"', false)
            ->assertSee('Asset mix, including cash')
            ->assertSee('Stocks and funds')
            ->assertDontSee('Us Equity')
            ->assertSee('Cash')
            ->assertSee('Largest holdings')
            ->assertSee('Each percent is a share of invested holdings, not of the whole account.')
            ->assertDontSee('aria-label="Largest holdings, cash excluded"', false);
    }

    public function test_domestic_equity_is_one_bucket_and_missing_sectors_are_explained(): void
    {
        $user = $this->customer();
        $account = $this->account($user, 'Taxable', 100000, 1000);
        $tagged = Security::query()->create([
            'symbol' => 'AAPL',
            'name' => 'Apple Inc.',
            'security_type' => 'stock',
            'asset_class' => 'US Equity',
        ]);
        $untagged = Security::query()->create([
            'symbol' => 'VTI',
            'name' => 'Vanguard Total Stock Market ETF',
            'security_type' => 'etf',
        ]);
        $bond = Security::query()->create([
            'symbol' => '002824BG4',
            'name' => 'Abbott Laboratories Note',
            'security_type' => 'bond',
        ]);
        foreach ([[$tagged, 40000], [$untagged, 30000], [$bond, 20000]] as [$security, $value]) {
            $account->holdings()->create([
                'security_id' => $security->id,
                'quantity' => 10,
                'market_value' => $value,
                'as_of_date' => now()->toDateString(),
            ]);
        }

        $this->actingAs($user)
            ->get(route('analytics.diversification'))
            ->assertOk()
            ->assertSee('Stocks and funds')
            ->assertSee('Bonds')
            ->assertDontSee('Us Equity')
            ->assertSee('Not enough sector data')
            ->assertSee('Sector tags cover too little of the portfolio to score.')
            ->assertSee('sector concentration was not fully scored');
    }

    public function test_diversification_chart_explains_an_empty_portfolio(): void
    {
        $user = $this->customer();
        $this->account($user, 'Empty brokerage', 0);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Diversification at a glance')
            ->assertSee('data-testid="allocation-donut-empty"', false)
            ->assertSee('No mix yet')
            ->assertSee('Connect holdings to see how the portfolio is spread across asset classes.')
            ->assertSee('No asset allocation is available yet.');
    }

    public function test_unclassified_holdings_are_labeled_instead_of_left_blank(): void
    {
        $user = $this->customer();
        $account = $this->account($user, 'Taxable', 1000);
        $security = Security::query()->create([
            'symbol' => 'XYZ',
            'name' => 'Unclassified position',
            'security_type' => 'option',
        ]);
        $account->holdings()->create([
            'security_id' => $security->id,
            'quantity' => 1,
            'price' => 1000,
            'market_value' => 1000,
            'as_of_date' => now()->toDateString(),
        ]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Other')
            ->assertSee('#94a3b8', false)
            ->assertSee('Sector data is not on file for these holdings.')
            ->assertSee('Geography is not reported for these holdings.');
    }

    public function test_questions_use_review_priorities_when_the_insight_is_current(): void
    {
        $suggestions = app(AdvisorQuestionSuggestions::class);
        $insight = new AiInsightRun([
            'status' => 'completed',
            'is_stale' => false,
            'generated_at' => now(),
            'priorities' => [
                ['title' => 'Why is one fund more expensive than the rest?'],
                ['title' => 'Should the cash stay this high?'],
                ['title' => 'What changed since the last review?'],
            ],
        ]);

        $questions = $suggestions->suggest([
            'latestAiInsight' => $insight,
            'analysisRun' => null,
            'openFindings' => collect(),
            'helm' => ['categories' => []],
        ], ['mix' => [], 'concentrations' => []]);

        $this->assertSame('Why is one fund more expensive than the rest?', $questions[0]['question']);
        $this->assertSame('review', $questions[0]['source']);
        $this->assertCount(3, $questions);
    }

    public function test_category_breakdown_is_the_fallback_without_score_history(): void
    {
        $user = $this->customer();
        $this->account($user, 'Brokerage', 1000);
        HelmScoreSnapshot::query()->create([
            'user_id' => $user->id,
            'overall_score' => 70,
            'data_completeness' => 1,
            'score_details' => [
                'categories' => [
                    'cost' => ['score' => 70, 'label' => 'Good'],
                ],
            ],
            'formula_version' => 'test',
            'calculated_for_date' => today(),
        ]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Category breakdown')
            ->assertDontSee('Helm Score over time');
    }

    public function test_annuity_account_balance_is_imported_as_a_holding(): void
    {
        $user = User::factory()->create();
        $connection = BrokerageConnection::query()->create([
            'user_id' => $user->id,
            'provider' => 'annuity-test',
            'brokerage_name' => 'Insurance Co',
            'status' => 'active',
        ]);

        app(BrokerageProviderManager::class)->register(new AnnuityOnlyProvider);

        app(BrokerageSyncService::class)->sync($connection, 'test');

        $account = InvestmentAccount::query()->where('user_id', $user->id)->first();
        $this->assertNotNull($account);
        $this->assertSame('annuity', $account->account_type);
        $this->assertEquals(180000, (float) $account->current_value);

        $holding = Holding::query()->where('investment_account_id', $account->id)->with('security')->first();
        $this->assertNotNull($holding);
        $this->assertSame('annuity', $holding->security->security_type);
        $this->assertSame('Annuity', $holding->security->asset_class);
        $this->assertEquals(180000, (float) $holding->market_value);
        $this->assertSame('Variable Annuity', $holding->security->name);

        $this->actingAs($this->readyCustomer($user))
            ->get(route('accounts.holdings.index', $account))
            ->assertOk()
            ->assertSee('Variable Annuity')
            ->assertSee('180,000.00');
    }

    public function test_priced_annuity_position_is_kept_beside_other_holdings(): void
    {
        $user = User::factory()->create();
        $connection = BrokerageConnection::query()->create([
            'user_id' => $user->id,
            'provider' => 'annuity-position-test',
            'brokerage_name' => 'Brokerage',
            'status' => 'active',
        ]);

        app(BrokerageProviderManager::class)->register(new AnnuityPositionProvider);
        app(BrokerageSyncService::class)->sync($connection, 'test');

        $account = InvestmentAccount::query()->where('user_id', $user->id)->first();
        $names = Holding::query()
            ->where('investment_account_id', $account->id)
            ->with('security')
            ->get()
            ->map(fn (Holding $holding) => $holding->security->name)
            ->all();

        $this->assertContains('Apple Inc.', $names);
        $this->assertContains('Jackson National Annuity', $names);

        $overview = app(DiversificationOverview::class)->fromAccounts(
            InvestmentAccount::query()->where('user_id', $user->id)->with('holdings.security')->get(),
        );
        $labels = collect($overview['mix'])->pluck('label')->all();
        $this->assertContains('Annuities', $labels);
    }

    public function test_cost_page_leads_with_one_annual_number(): void
    {
        $user = $this->customer();
        $account = $this->account($user, 'Advisory account', 100000);
        $account->update([
            'annual_advisory_fee_rate' => 0.01,
            'annual_account_fee' => 50,
        ]);
        $fund = Security::query()->create([
            'symbol' => 'ABCDX',
            'name' => 'Expensive Fund',
            'security_type' => 'mutual_fund',
            'expense_ratio' => 0.0075,
        ]);
        $account->holdings()->create([
            'security_id' => $fund->id,
            'quantity' => 1000,
            'price' => 100,
            'market_value' => 100000,
            'as_of_date' => now()->toDateString(),
        ]);

        $this->actingAs($user)
            ->get(route('analytics.costs'))
            ->assertOk()
            ->assertSee('Estimated cost this year')
            ->assertSee('Advice')
            ->assertSee('Fund expenses')
            ->assertSee('Account detail, comparison, and how this is calculated')
            ->assertDontSee('Cost & Value Analysis')
            ->assertDontSee('incremental cost rate');
    }

    public function test_technical_failures_are_not_shown_verbatim(): void
    {
        $explainer = app(ReviewFailureExplainer::class);
        $run = new PortfolioAnalysisRun([
            'status' => 'failed',
            'current_step' => 'failed',
            'failed_at' => now(),
            'error_message' => "SQLSTATE[42000]: Syntax error near 'secret' /vendor/laravel/framework",
        ]);

        $explanation = $explainer->explain($run, collect(), collect());

        $this->assertStringNotContainsString('SQLSTATE', $explanation['summary']);
        $this->assertStringNotContainsString('secret', $explanation['summary']);
    }

    private function customer(): User
    {
        $user = User::factory()->create([
            'onboarding_completed_at' => now(),
        ]);
        $user->investorProfile()->create([
            'primary_objective' => 'growth',
            'investment_experience' => 'beginner',
            'risk_tolerance' => 'moderate',
        ]);

        return $user;
    }

    private function readyCustomer(User $user): User
    {
        $user->forceFill(['onboarding_completed_at' => now()])->save();
        $user->investorProfile()->create([
            'primary_objective' => 'growth',
            'investment_experience' => 'beginner',
            'risk_tolerance' => 'moderate',
        ]);

        return $user;
    }

    private function account(User $user, string $name, float $value, float $cash = 0): InvestmentAccount
    {
        return $user->investmentAccounts()->create([
            'name' => $name,
            'account_type' => 'individual',
            'currency' => 'USD',
            'current_value' => $value,
            'cash_value' => $cash,
            'status' => 'active',
        ]);
    }
}

class AnnuityOnlyProvider implements BrokerageProviderInterface
{
    public function providerName(): string
    {
        return 'annuity-test';
    }

    public function registerUser(User $user): BrokerageProviderUser
    {
        throw new \RuntimeException('Not used.');
    }

    public function createConnectionUrl(User $user, string $redirectUrl, ?string $brokerageSlug = null, ?BrokerageConnection $reconnect = null): string
    {
        return $redirectUrl;
    }

    public function listConnections(User $user): Collection
    {
        return collect();
    }

    public function getAccounts(BrokerageConnection $connection): Collection
    {
        return collect([
            new BrokerageAccountData(
                providerAccountId: 'annuity-account-1',
                name: 'Variable Annuity',
                institutionName: 'Insurance Co',
                accountType: 'annuity',
                accountNumberMask: '2222',
                totalValue: 180000,
                cashValue: 180000,
                metadata: ['kind' => 'annuity'],
            ),
        ]);
    }

    public function getPositions(BrokerageConnection $connection, string $providerAccountId): Collection
    {
        return collect();
    }

    public function getTransactions(BrokerageConnection $connection, string $providerAccountId, ?string $cursor = null): Collection
    {
        return collect();
    }

    public function requestRefresh(BrokerageConnection $connection): void {}

    public function disconnect(BrokerageConnection $connection): void {}
}

class AnnuityPositionProvider implements BrokerageProviderInterface
{
    public function providerName(): string
    {
        return 'annuity-position-test';
    }

    public function registerUser(User $user): BrokerageProviderUser
    {
        throw new \RuntimeException('Not used.');
    }

    public function createConnectionUrl(User $user, string $redirectUrl, ?string $brokerageSlug = null, ?BrokerageConnection $reconnect = null): string
    {
        return $redirectUrl;
    }

    public function listConnections(User $user): Collection
    {
        return collect();
    }

    public function getAccounts(BrokerageConnection $connection): Collection
    {
        return collect([
            new BrokerageAccountData(
                providerAccountId: 'brokerage-account-1',
                name: 'Individual brokerage',
                institutionName: 'Brokerage',
                accountType: 'individual',
                accountNumberMask: '3333',
                totalValue: 150000,
                cashValue: 0,
                metadata: [],
            ),
        ]);
    }

    public function getPositions(BrokerageConnection $connection, string $providerAccountId): Collection
    {
        return collect([
            new BrokeragePositionData(
                providerPositionId: 'pos-aapl',
                providerSecurityId: 'sec-aapl',
                symbol: 'AAPL',
                name: 'Apple Inc.',
                securityType: 'stock',
                assetClass: 'US Equity',
                sector: 'Technology',
                quantity: 100,
                price: 200,
                marketValue: 20000,
                costBasis: 15000,
                expenseRatio: null,
            ),
            new BrokeragePositionData(
                providerPositionId: 'pos-annuity',
                providerSecurityId: 'sec-annuity',
                symbol: null,
                name: 'Jackson National Annuity',
                securityType: 'annuity',
                assetClass: 'Annuity',
                sector: null,
                quantity: 1,
                price: 130000,
                marketValue: 130000,
                costBasis: 100000,
                expenseRatio: null,
            ),
        ]);
    }

    public function getTransactions(BrokerageConnection $connection, string $providerAccountId, ?string $cursor = null): Collection
    {
        return collect();
    }

    public function requestRefresh(BrokerageConnection $connection): void {}

    public function disconnect(BrokerageConnection $connection): void {}
}
