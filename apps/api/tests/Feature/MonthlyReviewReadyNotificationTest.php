<?php

namespace Tests\Feature;

use App\Models\MonthlyPortfolioReview;
use App\Models\User;
use App\Notifications\MonthlyPortfolioReviewReadyNotification;
use App\Services\Portfolio\MonthlyReviewReadyNotifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MonthlyReviewReadyNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_completed_review_alert_is_sent_once_and_blocked_review_is_not_announced(): void
    {
        $customer = User::factory()->create();
        $review = MonthlyPortfolioReview::query()->create([
            'user_id' => $customer->id,
            'period_start' => '2026-08-01',
            'period_end' => '2026-08-31',
            'generated_at' => now(),
            'status' => MonthlyPortfolioReview::STATUS_BLOCKED,
            'headline' => 'Monthly review',
            'summary' => 'Summary',
        ]);

        $notifier = app(MonthlyReviewReadyNotifier::class);
        $notifier->notifyOnce($customer, $review);
        $this->assertSame(0, $customer->notifications()->count());

        $review->update(['status' => MonthlyPortfolioReview::STATUS_COMPLETED]);
        $notifier->notifyOnce($customer, $review);
        $notifier->notifyOnce($customer, $review);

        $this->assertSame(1, $customer->notifications()->count());
        $this->assertSame('monthly_review_ready', $customer->notifications()->first()->data['type']);
    }

    public function test_customer_preview_can_open_monthly_review_without_marking_the_alert_as_read(): void
    {
        $this->withoutVite();

        $staff = User::factory()->create(['is_admin' => true]);
        $customer = User::factory()->create();
        $customer->subscriptions()->create([
            'type' => 'default',
            'stripe_id' => 'sub_monthly_review_preview_test',
            'stripe_status' => 'active',
        ]);

        $review = MonthlyPortfolioReview::query()->create([
            'user_id' => $customer->id,
            'period_start' => '2026-11-01',
            'period_end' => '2026-11-30',
            'generated_at' => now(),
            'status' => MonthlyPortfolioReview::STATUS_COMPLETED,
            'headline' => 'Monthly review',
            'summary' => 'Summary',
        ]);

        $customer->notify(new MonthlyPortfolioReviewReadyNotification($review));
        $notification = $customer->notifications()->firstOrFail();
        $reviewUrl = route('monthly-reviews.show', $review);
        $readUrl = route('notifications.read', $notification);

        $this->actingAs($staff)
            ->withSession([
                'customer_preview.staff_user_id' => $staff->id,
                'customer_preview.customer_user_id' => $customer->id,
                'customer_preview.expires_at' => now()->addMinutes(10)->timestamp,
            ])
            ->get(route('notifications.index'))
            ->assertOk()
            ->assertSee('href="'.$reviewUrl.'"', false)
            ->assertDontSee('action="'.$readUrl.'"', false)
            ->assertDontSee('action="'.route('notifications.destroy', $notification).'"', false)
            ->assertDontSee('action="'.route('notifications.read-all').'"', false);

        $this->actingAs($staff)
            ->get($reviewUrl)
            ->assertOk()
            ->assertViewHas('review', fn (MonthlyPortfolioReview $shownReview) => $shownReview->is($review));

        $this->assertNull($notification->fresh()->read_at);
    }
}
