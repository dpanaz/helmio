<?php

namespace App\Jobs;

use App\Contracts\AI\AiInsightProviderInterface;
use App\Models\AiInsightRun;
use App\Models\User;
use App\Models\PortfolioAnalysisRun;
use App\Services\AI\AiPortfolioContextService;
use App\Services\AI\AiPortfolioInsightService;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Throwable;

class GenerateAiPortfolioInsight implements
    ShouldQueue,
    ShouldBeUnique
{
    use Queueable;

    public int $uniqueFor = 300;

    /*
     * retryUntil() takes precedence over this count while analytics is
     * still running. Real exceptions are still capped by $maxExceptions.
     */
    public int $tries = 120;

    public int $maxExceptions = 3;

    /*
     * OpenAI's HTTP timeout is 90s. Stay above that and below the queue
     * connection retry_after (390s) so the worker does not re-pick the job
     * while the provider call is still in flight.
     */
    public int $timeout = 150;

    public function retryUntil(): DateTimeInterface
    {
        // Portfolio analytics can pause on market-data credits for days.
        // Waiting here must not exhaust $tries before that run finishes.
        return now()->addDays(7);
    }

    public function __construct(
        public readonly int $userId,
        public readonly string $trigger =
            'portfolio_changed',
    ) {
        $this->onQueue('ai-insights');
    }

    public function uniqueId(): string
    {
        return 'user-'.$this->userId;
    }

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [
            (new WithoutOverlapping(
                'ai-insight-user-'.$this->userId,
            ))
                ->releaseAfter(60)
                ->expireAfter(360),
        ];
    }

    public function handle(
        AiPortfolioInsightService $insightService,
    ): void {
        $user = User::query()->find(
            $this->userId,
        );

        if ($user === null) {
            return;
        }

        $analysis = PortfolioAnalysisRun::query()->where('user_id', $this->userId)->latest('id')->first();
        if ($analysis !== null && $analysis->status !== PortfolioAnalysisRun::STATUS_READY) {
            if ($analysis->status !== PortfolioAnalysisRun::STATUS_FAILED) {
                $this->release(120);
            }
            return;
        }

        $latestInsight = AiInsightRun::query()
            ->where(
                'user_id',
                $user->id,
            )
            ->latest('generated_at')
            ->first();

        /*
         * Manual requests should always generate a fresh insight.
         *
         * Automatic jobs can safely exit if another request already
         * generated a current insight while this job was waiting.
         */
        $forceGeneration = in_array(
            $this->trigger,
            [
                'manual',
                'manual_regenerate',
            ],
            true,
        );

        if (
            ! $forceGeneration
            && $latestInsight !== null
            && ! $latestInsight->is_stale
            && $latestInsight->status === AiInsightRun::STATUS_COMPLETED
            && ($analysis?->completed_at === null || $latestInsight->generated_at?->gte($analysis->completed_at))
        ) {
            return;
        }

        $insightService->generate(
            $user,
        );
    }

    public function failed(
        ?Throwable $exception,
    ): void {
        if (User::query()->whereKey($this->userId)->doesntExist()) {
            return;
        }

        $providerName = 'unrecorded';
        $model = null;

        try {
            $provider = app(AiInsightProviderInterface::class);
            $providerName = $provider->providerName();
            $model = $provider->modelName();
        } catch (Throwable) {
            // Record the failure even when the provider cannot be resolved.
        }

        AiInsightRun::query()->create([
            'user_id' => $this->userId,
            'provider' => $providerName,
            'model' => $model,
            'status' => AiInsightRun::STATUS_FAILED,
            'is_stale' => false,
            'context_version' => AiPortfolioContextService::CONTEXT_VERSION,
            'prompt_version' => AiPortfolioInsightService::PROMPT_VERSION,
            'headline' => 'Insight generation failed',
            'summary' => 'Helmio could not generate the portfolio insight.',
            'priorities' => [],
            'positive_changes' => [],
            'limitations' => [],
            'context_snapshot' => [],
            'response_payload' => null,
            'generated_at' => now(),
            'error_message' => $exception?->getMessage()
                ?? 'Portfolio insight generation failed before it could finish.',
        ]);
    }

    /**
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [
            60,
            180,
            300,
        ];
    }
}