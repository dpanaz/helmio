<?php

namespace Tests\Feature;

use App\Models\Holding;
use App\Models\InvestorProfile;
use App\Models\Security;
use App\Models\SecurityPrice;
use App\Models\StaffRole;
use App\Models\User;
use App\Services\Billing\SubscriptionAccessService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MissingHistoricalPricesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->mock(SubscriptionAccessService::class, function ($mock): void {
            $mock->shouldReceive('hasPremiumAccess')->andReturn(true);
            $mock->shouldReceive('status')->andReturn([
                'has_access' => true,
                'subscribed' => true,
                'on_trial' => false,
                'on_grace_period' => false,
            ]);
        });
    }

    public function test_staff_see_only_the_securities_that_block_performance(): void
    {
        $customer = $this->customer();
        $unpriced = $this->security('VTSAX', 'Total Stock Market', 'mutual_fund');
        $covered = $this->security('AAPL', 'Already Priced', 'equity');
        $late = $this->security('LATE', 'Recent Fund', 'mutual_fund');
        $cash = $this->security('SPAXX', 'Sweep Cash', 'cash');
        $this->holding($customer, $unpriced);
        $this->holding($customer, $covered);
        $this->holding($customer, $late);
        $this->holding($customer, $cash);
        SecurityPrice::query()->create([
            'security_id' => $covered->id,
            'price_date' => now()->subYear()->subDay()->toDateString(),
            'close_price' => 100,
        ]);
        SecurityPrice::query()->create([
            'security_id' => $late->id,
            'price_date' => now()->toDateString(),
            'close_price' => 10,
        ]);

        $this->actingAs($this->admin())
            ->get(route('admin.customers.show', $customer))
            ->assertOk()
            ->assertSee('Securities missing historical prices')
            ->assertSee('VTSAX')
            ->assertSee('No historical prices are stored.')
            ->assertSee('LATE')
            ->assertSee('First stored price is')
            ->assertDontSee('Already Priced')
            ->assertDontSee('Sweep Cash');
    }

    public function test_customer_preview_shows_the_list_on_the_performance_page(): void
    {
        $customer = $this->customer();
        $this->holding($customer, $this->security('VTSAX', 'Total Stock Market', 'mutual_fund'));

        $this->actingAs($this->admin())
            ->post(route('admin.customers.preview.store', $customer))
            ->assertRedirect(route('dashboard'));

        $this->get(route('dashboard.categories.show', 'performance'))
            ->assertOk()
            ->assertSee('VTSAX')
            ->assertSee('No historical prices are stored.');

        $this->actingAs($customer)
            ->get(route('dashboard.categories.show', 'performance'))
            ->assertOk()
            ->assertDontSee('Securities missing historical prices');
    }

    private function customer(): User
    {
        $user = User::factory()->create([
            'onboarding_completed_at' => now(),
            'email_verified_at' => now(),
        ]);
        InvestorProfile::query()->create([
            'user_id' => $user->id,
            'primary_objective' => 'growth',
            'investment_experience' => 'beginner',
            'risk_tolerance' => 'moderate',
        ]);

        return $user;
    }

    private function admin(): User
    {
        $admin = User::factory()->create(['email_verified_at' => now()]);
        $admin->staffRoles()->attach(StaffRole::where('slug', 'admin')->firstOrFail());

        return $admin;
    }

    private function security(string $symbol, string $name, string $type): Security
    {
        return Security::query()->create([
            'symbol' => $symbol,
            'name' => $name,
            'security_type' => $type,
        ]);
    }

    private function holding(User $user, Security $security): void
    {
        $account = $user->investmentAccounts()->create([
            'name' => $security->symbol.' account',
            'account_type' => 'brokerage',
            'currency' => 'USD',
        ]);
        Holding::query()->create([
            'investment_account_id' => $account->id,
            'security_id' => $security->id,
            'quantity' => 10,
            'as_of_date' => now()->toDateString(),
        ]);
    }
}
