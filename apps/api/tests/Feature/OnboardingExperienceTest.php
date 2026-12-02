<?php

namespace Tests\Feature;

use App\Models\AuditRun;
use App\Models\InvestorProfile;
use App\Models\SupportConversation;
use App\Models\User;
use App\Services\AdvisorAudit\AdvisorAuditNotificationService;
use App\Services\Billing\SubscriptionAccessService;
use App\Services\Support\UnreadSupportService;
use App\Services\Support\WelcomeConversationService;
use App\Support\PasswordHint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OnboardingExperienceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config()->set('app.registration_open', true);
        $this->mock(SubscriptionAccessService::class, function ($mock): void {
            $mock->shouldReceive('hasPremiumAccess')->andReturn(false);
            $mock->shouldReceive('status')->andReturn([
                'has_access' => false,
                'subscribed' => false,
                'on_trial' => false,
                'on_grace_period' => false,
            ]);
        });
    }

    private function investor(): User
    {
        $user = User::factory()->create();
        InvestorProfile::query()->create([
            'user_id' => $user->id,
            'primary_objective' => 'growth',
            'investment_experience' => 'beginner',
            'risk_tolerance' => 'moderate',
        ]);

        return $user;
    }

    public function test_setup_screens_share_one_stepper_and_a_focused_layout(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('onboarding.profile'))
            ->assertOk()
            ->assertSee('About you')
            ->assertSee('Link accounts')
            ->assertSee('Choose a plan')
            ->assertDontSee('Install Helmio')
            ->assertDontSee('Cost Analysis');

        InvestorProfile::query()->create([
            'user_id' => $user->id,
            'primary_objective' => 'growth',
            'investment_experience' => 'beginner',
            'risk_tolerance' => 'moderate',
        ]);
        $user->unsetRelation('investorProfile');

        $this->get(route('onboarding.connect'))
            ->assertOk()
            ->assertSee('About you')
            ->assertSee('Link accounts')
            ->assertSee('Choose a plan')
            ->assertSee('Continue to secure portal')
            ->assertSee('nothing is charged until the trial ends')
            ->assertSee('Upload a statement instead')
            ->assertDontSee('View Connections')
            ->assertDontSee('Connection Name');
    }

    public function test_leaving_the_portal_without_a_connection_offers_a_way_forward(): void
    {
        $user = $this->investor();
        $user->brokerageConnections()->create([
            'provider' => 'snaptrade',
            'status' => 'pending',
            'read_only' => true,
        ]);

        $this->actingAs($user)->get(route('dashboard'))
            ->assertRedirect(route('onboarding.connect'))
            ->assertSessionHas('onboarding_notice', 'Finish linking an account to see your dashboard.');

        $this->get(route('onboarding.accounts'))->assertRedirect(route('onboarding.connect'));
        $this->get(route('onboarding.connect'))
            ->assertOk()
            ->assertSee('did not finish')
            ->assertSee('Upload a statement instead');

        $this->get(route('billing.pricing'))
            ->assertOk()
            ->assertSee('Finish linking an account before you add a card')
            ->assertSee('Choose a plan');

        $this->get(route('brokerage-connections.index'))
            ->assertRedirect(route('billing.pricing'))
            ->assertSessionHas('onboarding_notice');

        $this->get(route('statements.create'))->assertOk()->assertSee('Step 2 of 3 · Link accounts');
    }

    public function test_a_connected_account_that_has_not_synced_explains_the_wait(): void
    {
        $user = $this->investor();
        $user->brokerageConnections()->create([
            'provider' => 'snaptrade',
            'status' => 'active',
            'read_only' => true,
        ]);

        $this->actingAs($user)->get(route('onboarding.accounts'))
            ->assertOk()
            ->assertSee('Waiting for your accounts')
            ->assertSee('Checking for your account list')
            ->assertSee('Connect again')
            ->assertSee('Upload a statement instead')
            ->assertSee('Link accounts')
            ->assertDontSee('Account profiles');
    }

    public function test_register_page_shows_the_password_rule_and_a_visibility_toggle(): void
    {
        $this->get(route('register'))
            ->assertOk()
            ->assertSee(PasswordHint::text(), false)
            ->assertSee('Show', false)
            ->assertSee('Hide', false)
            ->assertSee('Already have an account?', false);
    }

    public function test_welcome_message_is_not_an_unread_ticket(): void
    {
        $user = User::factory()->create();
        $conversation = app(WelcomeConversationService::class)->createFor($user);

        $this->assertSame(SupportConversation::STATUS_RESOLVED, $conversation->status);
        $this->assertNotNull($conversation->customer_last_read_at);
        $this->assertSame(0, app(UnreadSupportService::class)->countFor($user->id));

        $this->actingAs($user)->get(route('support.index'))
            ->assertOk()
            ->assertDontSee('1 unread support conversations');
    }

    public function test_advisor_audit_notification_waits_for_portfolio_data(): void
    {
        $user = User::factory()->create();
        $empty = AuditRun::query()->create([
            'user_id' => $user->id,
            'calculated_for_date' => today(),
            'formula_version' => 'test',
            'audit_score' => null,
            'category_scores' => [],
        ]);

        app(AdvisorAuditNotificationService::class)->sendInApp($user, $empty);

        $this->assertSame(0, $user->notifications()->count());

        $user->investmentAccounts()->create([
            'name' => 'IRA',
            'account_type' => 'traditional_ira',
            'currency' => 'USD',
        ]);
        $scored = AuditRun::query()->create([
            'user_id' => $user->id,
            'calculated_for_date' => today()->subDay(),
            'formula_version' => 'test',
            'audit_score' => 84,
            'category_scores' => [],
        ]);

        app(AdvisorAuditNotificationService::class)->sendInApp($user, $scored);

        $this->assertSame(1, $user->notifications()->count());
        $this->assertSame('Advisor Audit complete', $user->notifications()->first()->data['title']);
    }

    public function test_homepage_sample_scores_agree_before_the_dial_animates(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        $this->assertStringContainsString('Helm Score 84 out of 100', $html);
        $this->assertStringContainsString('Portfolio turnover is elevated', $html);
        $this->assertStringNotContainsString('High portfolio turnover detected', $html);
        $this->assertStringNotContainsString("scoreElement.textContent = '0'", $html);
    }
}
