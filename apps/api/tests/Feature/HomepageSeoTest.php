<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Billing\BillingPlanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HomepageSeoTest extends TestCase
{
    use RefreshDatabase;

    public function test_homepage_head_has_title_canonical_social_and_structured_data(): void
    {
        $response = $this->get('/')->assertOk();

        $response
            ->assertSee('<title>Helmio — Independent Oversight of Your Financial Advisor</title>', false)
            ->assertSee('<link rel="canonical" href="https://myhelmio.com/">', false)
            ->assertSee('<meta name="robots" content="index,follow">', false)
            ->assertSee('content="Get an independent second look at your financial advisor. Helmio monitors fees, trading, risk, tax, and diversification—then shows what deserves attention."', false)
            ->assertSee('<meta property="og:title"', false)
            ->assertSee('<meta property="og:url" content="https://myhelmio.com/">', false)
            ->assertSee('<meta property="og:image" content="https://myhelmio.com/images/og-home.png">', false)
            ->assertSee('<meta name="twitter:card" content="summary_large_image">', false)
            ->assertSee('<meta name="twitter:image" content="https://myhelmio.com/images/og-home.png">', false)
            ->assertSee('"@type":"Organization"', false)
            ->assertSee('"@type":"WebSite"', false);

        preg_match('/<script type="application\/ld\+json">(.*?)<\/script>/s', $response->getContent(), $matches);
        $this->assertNotEmpty($matches[1] ?? null, 'JSON-LD block is missing');
        $this->assertIsArray(json_decode($matches[1], true), 'JSON-LD must be valid JSON');
    }

    public function test_helm_score_gauge_is_rendered_on_the_server(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('data-score="84"', false)
            ->assertSee('stroke-dasharray="84 100"', false)
            ->assertSee('rotate(151.2 210 205)', false);
    }

    public function test_guest_sees_trial_and_price_matching_pricing_settings(): void
    {
        app(BillingPlanService::class)->update(['monthly_amount' => '14.95']);

        $this->get('/')
            ->assertOk()
            ->assertSee('14-day free trial. Then $14.95/month. Add a card at checkout, after you connect an account. Nothing is charged until the trial ends, and you can cancel any time.', false)
            ->assertSee(route('billing.pricing'), false)
            ->assertSee(route('marketing.security'), false);
    }

    public function test_signed_in_visitor_does_not_see_the_trial_line(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/')
            ->assertOk()
            ->assertDontSee('Cancel anytime.', false);
    }

    public function test_guest_pages_tell_the_notification_sync_to_stay_off(): void
    {
        $this->get('/')->assertSee('<meta name="helmio-auth" content="0">', false);
        $this->get(route('billing.pricing'))->assertSee('<meta name="helmio-auth" content="0">', false);
    }

    public function test_sitemap_lists_public_marketing_pages(): void
    {
        $sitemap = file_get_contents(public_path('sitemap.xml'));

        foreach (['/', '/pricing', '/security', '/how-it-works'] as $path) {
            $this->assertStringContainsString("<loc>https://myhelmio.com{$path}</loc>", $sitemap);
        }
    }

    public function test_icons_exist_with_the_sizes_the_manifest_declares(): void
    {
        $this->assertGreaterThan(0, filesize(public_path('favicon.ico')));

        $manifest = json_decode(file_get_contents(public_path('manifest.webmanifest')), true);

        foreach ($manifest['icons'] as $icon) {
            $path = public_path(ltrim($icon['src'], '/'));
            $this->assertFileExists($path);
            [$width, $height] = getimagesize($path);
            $this->assertSame($icon['sizes'], "{$width}x{$height}", $icon['src']);
        }

        $this->assertSame([180, 180], array_slice(getimagesize(public_path('apple-touch-icon.png')), 0, 2));
        $this->assertSame([1200, 630], array_slice(getimagesize(public_path('images/og-home.png')), 0, 2));
    }
}
