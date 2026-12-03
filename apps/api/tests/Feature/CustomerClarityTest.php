<?php

namespace Tests\Feature;

use App\Models\InvestorProfile;
use App\Models\User;
use App\Services\Billing\SubscriptionAccessService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerClarityTest extends TestCase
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

    private function customer(): User
    {
        $user = User::factory()->create(['onboarding_completed_at' => now()]);
        InvestorProfile::query()->create([
            'user_id' => $user->id,
            'primary_objective' => 'growth',
            'investment_experience' => 'beginner',
            'risk_tolerance' => 'moderate',
        ]);
        $user->investmentAccounts()->create([
            'name' => 'Retirement IRA',
            'account_type' => 'traditional_ira',
            'currency' => 'USD',
            'current_value' => 25000,
        ]);

        return $user;
    }

    public function test_dashboard_speaks_in_one_score_language_and_hides_internal_details(): void
    {
        $this->actingAs($this->customer())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('How your portfolio looks')
            ->assertSee('It cannot place trades or move money')
            ->assertSee('Excellent or very good, 80+')
            ->assertSee('Nothing is sent until you submit it')
            ->assertDontSee('Formula version')
            ->assertDontSee('Strong 80+')
            ->assertDontSee('Your investment overview');
    }

    public function test_profile_is_readable_on_the_dark_app(): void
    {
        $this->actingAs($this->customer())
            ->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('Update your name and email address.')
            ->assertSee('Use at least 8 characters.')
            ->assertSee('Uninvested cash')
            ->assertDontSee('text-gray-800')
            ->assertDontSee('Cash Drag');
    }

    public function test_manual_account_form_does_not_look_like_a_test_tool(): void
    {
        $this->actingAs($this->customer())
            ->get(route('accounts.create'))
            ->assertOk()
            ->assertSee('Most people connect a brokerage instead')
            ->assertSee('Connect a brokerage')
            ->assertDontSee('for testing');

        $this->get(route('accounts.index'))
            ->assertOk()
            ->assertSee('Helmio cannot place trades or move money')
            ->assertSee('Connect a brokerage')
            ->assertDontSee('Investor Profile supplies defaults')
            ->assertDontSee('kept separate');
    }
}
