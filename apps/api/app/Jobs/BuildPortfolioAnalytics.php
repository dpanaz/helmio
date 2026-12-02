<?php

namespace App\Jobs;

use App\Models\PortfolioAnalysisRun;
use App\Models\User;
use App\Services\Analytics\Pipeline\PortfolioAnalyticsPipelineService;
use App\Services\MarketData\TwelveDataRateLimited;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\RequestException;
use Throwable;

class BuildPortfolioAnalytics implements ShouldQueue
{
    use Queueable;

    // The retry deadline takes precedence over this count. Queue releases
    // still consume attempts while Twelve Data credits replenish.
    public int $tries = 120;

    public int $maxExceptions = 3;

    /*
     * One attempt imports at most a few Twelve Data symbols, then either
     * finishes the preloaded valuation history or releases to continue.
     * Keep this below the database/redis queue retry_after (390s) so a
     * running attempt is not reserved again.
     */
    public int $timeout = 300;

    public function __construct(
        public readonly int $analysisRunId,
    ) {
        $this->onQueue(
            'analytics',
        );
    }

    public function backoff(): array
    {
        return [
            30,
            60,
            300,
            900,
            3600,
        ];
    }

    public function retryUntil(): DateTimeInterface
    {
        // A historical backfill can span multiple daily credit resets.
        return now()->addDays(7);
    }

    public function handle(
        PortfolioAnalyticsPipelineService $pipeline,
    ): void {
        $run =
            PortfolioAnalysisRun::query()
                ->findOrFail(
                    $this->analysisRunId,
                );

        /*
         * If another delivery already completed this run,
         * there is nothing left to do.
         */
        if (
            $run->status
            === PortfolioAnalysisRun::STATUS_READY
        ) {
            return;
        }

        $user =
            User::query()
                ->findOrFail(
                    $run->user_id,
                );

        $run->update([
            'status' =>
                PortfolioAnalysisRun::STATUS_SYNCING,

            'current_step' =>
                'starting',

            'started_at' =>
                $run->started_at
                ?? now(),

            'failed_at' =>
                null,

            'error_message' =>
                null,
        ]);

        try {
            $result = $pipeline->run(
                user:
                    $user,

                run:
                    $run,
            );
        } catch (TwelveDataRateLimited|RequestException $exception) {
            if ($exception instanceof RequestException && $exception->response->status() !== 429) {
                throw $exception;
            }

            $this->release(
                $exception instanceof TwelveDataRateLimited
                    ? $exception->retryAfterSeconds
                    : TwelveDataRateLimited::retryDelayFor($exception->response),
            );

            return;
        }

        if (($result['deferred_price_imports'] ?? 0) > 0) {
            $this->release(10);

            return;
        }

        $run->markReady(
            $result,
        );
        GenerateAiPortfolioInsight::dispatch($run->user_id, 'analysis_ready');
    }

    public function failed(
        ?Throwable $exception,
    ): void {
        $run =
            PortfolioAnalysisRun::query()
                ->find(
                    $this->analysisRunId,
                );

        if ($run === null) {
            return;
        }

        $run->markFailed(
            $exception?->getMessage()
            ?? 'Portfolio analysis failed.',
        );
    }
}
