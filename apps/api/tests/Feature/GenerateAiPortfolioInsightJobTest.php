<?php

namespace Tests\Feature;

use App\Jobs\BuildPortfolioAnalytics;
use App\Jobs\GenerateAiPortfolioInsight;
use App\Models\AiInsightRun;
use App\Models\PortfolioAnalysisRun;
use App\Models\User;
use App\Services\AI\AiPortfolioInsightService;
use Illuminate\Contracts\Queue\Job as QueueJob;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class GenerateAiPortfolioInsightJobTest extends TestCase
{
    use RefreshDatabase;

    public function test_job_timeouts_stay_below_queue_retry_after(): void
    {
        $retryAfter = min(
            (int) config('queue.connections.database.retry_after'),
            (int) config('queue.connections.redis.retry_after'),
        );

        $analytics = new BuildPortfolioAnalytics(1);
        $insight = new GenerateAiPortfolioInsight(1);

        $this->assertLessThan($retryAfter, $analytics->timeout);
        $this->assertLessThan($retryAfter, $insight->timeout);
        $this->assertGreaterThan(
            now()->addDays(6)->timestamp,
            $insight->retryUntil()->getTimestamp(),
        );
    }

    public function test_waiting_for_analytics_releases_without_calling_the_provider(): void
    {
        $user = User::factory()->create();
        PortfolioAnalysisRun::query()->create([
            'user_id' => $user->id,
            'status' => PortfolioAnalysisRun::STATUS_SYNCING,
        ]);

        $service = Mockery::mock(AiPortfolioInsightService::class);
        $service->shouldReceive('generate')->never();

        $queueJob = Mockery::mock(QueueJob::class);
        $queueJob->shouldReceive('release')->once()->with(120);

        (new GenerateAiPortfolioInsight($user->id))
            ->setJob($queueJob)
            ->handle($service);
    }

    public function test_queue_failure_is_recorded_on_the_insight_run(): void
    {
        $user = User::factory()->create();

        (new GenerateAiPortfolioInsight($user->id))
            ->failed(new RuntimeException(
                'GenerateAiPortfolioInsight has been attempted too many times.',
            ));

        $this->assertDatabaseHas('ai_insight_runs', [
            'user_id' => $user->id,
            'status' => AiInsightRun::STATUS_FAILED,
        ]);
        $this->assertStringContainsString(
            'attempted too many times',
            AiInsightRun::query()->where('user_id', $user->id)->value('error_message'),
        );
    }
}
