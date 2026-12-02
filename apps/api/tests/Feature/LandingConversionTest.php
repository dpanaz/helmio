<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Billing\BillingPlanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LandingConversionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('app.registration_open', true);
    }

    public function test_homepage_uses_the_founder_headline_by_default(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('I built Helmio after my parents were', false)
            ->assertSee('ripped off by their advisor.', false)
            ->assertSee('Sample portfolio', false)
            ->assertSee('[TODO: founder photo]', false)
            ->assertSee('[TODO: fee %]', false)
            ->assertSee('[TODO: brokerage 1]', false)
            ->assertSee('Not investment advice', false)
            ->assertSee('Add a card at checkout, after you connect an account.', false)
            ->assertSee(route('marketing.advisor-fees'), false)
            ->assertSee(route('marketing.about'), false)
            ->assertDontSee('posthog.init', false)
            ->assertDontSee('googletagmanager.com', false);
    }

    public function test_feature_headline_can_be_restored(): void
    {
        config()->set('marketing.hero_variant', 'feature');

        $this->get('/')
            ->assertOk()
            ->assertSee('inside your portfolio.', false)
            ->assertSee('I built Helmio after I discovered my parents were being ripped off by their financial advisor.', false)
            ->assertDontSee('I built Helmio after my parents were', false);
    }

    public function test_about_page_is_public_and_keeps_placeholders(): void
    {
        $this->get(route('marketing.about'))
            ->assertOk()
            ->assertSee('About Helmio', false)
            ->assertSee('[TODO: founder photo]', false)
            ->assertSee('[TODO: last name]', false)
            ->assertSee('[TODO: your email]', false)
            ->assertSee('[TODO: legal entity name]', false)
            ->assertSee('[TODO: city, state]', false)
            ->assertSee('does not provide investment, tax, legal, or accounting advice', false);
    }

    public function test_sitemap_lists_about_and_the_topic_pages(): void
    {
        $sitemap = file_get_contents(public_path('sitemap.xml'));

        foreach ([
            '/about',
            '/check-my-financial-advisor',
            '/financial-advisor-fees',
            '/financial-advisor-performance',
            '/portfolio-churning',
            '/portfolio-diversification',
            '/portfolio-risk',
            '/investment-tax-efficiency',
        ] as $path) {
            $this->assertStringContainsString("<loc>https://myhelmio.com{$path}</loc>", $sitemap);
        }
    }

    public function test_pricing_keeps_the_selected_plan_on_the_way_to_register(): void
    {
        $this->get(route('billing.pricing'))
            ->assertOk()
            ->assertSee(route('register', ['plan' => 'monthly']), false)
            ->assertSee(route('register', ['plan' => 'annual']), false)
            ->assertSee('Start free trial', false)
            ->assertSee('Add a card at checkout, after you connect an account.', false);
    }

    public function test_register_page_names_the_trial_and_the_selected_plan(): void
    {
        app(BillingPlanService::class)->update([
            'monthly_amount' => '14.95',
            'annual_amount' => '149.95',
        ]);

        $this->get(route('register', ['plan' => 'annual']))
            ->assertOk()
            ->assertSee('Create your Helmio account · 14-day free trial', false)
            ->assertSee('Annual plan', false)
            ->assertSee('$149.95/year', false)
            ->assertSee('You’ll add a card at checkout, after you connect an account.', false)
            ->assertSee('name="plan" value="annual"', false);
    }

    public function test_registration_stores_the_plan_and_campaign_and_sends_signup_when_configured(): void
    {
        Http::fake();

        config()->set('analytics.provider', 'posthog');
        config()->set('analytics.key', 'phc_test_key');
        config()->set('analytics.host', 'https://us.i.posthog.com');

        $this->get('/?utm_source=newsletter&utm_medium=email&utm_campaign=spring');

        $this->post('/register', [
            'name' => 'Ada Investor',
            'email' => 'ada@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'plan' => 'annual',
        ])->assertRedirect(route('dashboard', absolute: false));

        $user = User::query()->where('email', 'ada@example.com')->firstOrFail();

        $this->assertSame('annual', $user->signup_attribution['plan']);
        $this->assertSame('newsletter', $user->signup_attribution['utm_source']);
        $this->assertSame('email', $user->signup_attribution['utm_medium']);
        $this->assertSame('spring', $user->signup_attribution['utm_campaign']);
        $this->assertSame('annual', session('selected_plan'));

        Http::assertSent(function ($request) use ($user) {
            $body = $request->data();

            return str_contains($request->url(), '/capture/')
                && ($body['event'] ?? null) === 'signup_complete'
                && ($body['distinct_id'] ?? null) === 'user:'.$user->id
                && ($body['properties']['plan'] ?? null) === 'annual'
                && ($body['properties']['utm_source'] ?? null) === 'newsletter';
        });
    }

    public function test_analytics_snippet_renders_only_when_configured(): void
    {
        config()->set('analytics.provider', 'ga4');
        config()->set('analytics.key', '');

        $this->get('/')->assertDontSee('googletagmanager.com', false);

        config()->set('analytics.key', 'G-HELMIOTEST');

        $this->get('/')
            ->assertSee('googletagmanager.com/gtag/js?id=G-HELMIOTEST', false)
            ->assertSee('send_page_view: false', false);
    }
}
