<?php

namespace App\Services\Dashboard;

use App\Models\BrokerageConnection;
use App\Models\InvestmentAccount;
use App\Models\PortfolioAnalysisRun;
use App\Support\SafeFailureMessage;
use Illuminate\Support\Collection;

/**
 * Turns a failed portfolio review into plain language: what was missing,
 * when Helmio last tried, and what the customer can do next.
 */
class ReviewFailureExplainer
{
    /**
     * @param  Collection<int, InvestmentAccount>  $accounts
     * @param  Collection<int, BrokerageConnection>  $connections
     * @return array<string, mixed>
     */
    public function explain(
        ?PortfolioAnalysisRun $run,
        Collection $accounts,
        Collection $connections,
    ): array {
        if ($run === null) {
            return [
                'status' => 'none',
                'headline' => 'No review has been run yet',
                'summary' => 'Connect an account, then Helmio can review the portfolio.',
                'attempted_at' => null,
                'step_label' => null,
                'issues' => [],
                'actions' => [
                    $this->action('Connect an account', 'accounts.index', 'Link a brokerage or add an account so there is something to review.'),
                ],
            ];
        }

        $failed = $run->status === PortfolioAnalysisRun::STATUS_FAILED;
        $cause = $this->cause($run);
        $issues = $this->issues($accounts, $connections, $cause);

        return [
            'status' => $failed ? 'failed' : (string) $run->status,
            'headline' => $failed
                ? 'The latest review could not finish'
                : 'Latest review status',
            'summary' => $failed
                ? $cause['summary']
                : 'This review finished. The details below describe the last attempt.',
            'attempted_at' => $run->failed_at ?? $run->started_at ?? $run->updated_at,
            'step_label' => $this->stepLabel((string) $run->current_step),
            'issues' => $issues,
            'actions' => $this->actions($connections, $failed),
        ];
    }

    /**
     * @return array{summary: string, code: string}
     */
    private function cause(PortfolioAnalysisRun $run): array
    {
        $raw = SafeFailureMessage::redact($run->error_message);
        $text = strtolower($raw);
        $step = strtolower((string) $run->current_step);

        if (
            str_contains($text, 'timeout')
            || str_contains($text, 'timed out')
            || str_contains($text, 'maxattempts')
        ) {
            return [
                'code' => 'timeout',
                'summary' => 'Gathering market history took too long, so the review stopped before it could finish. Trying again usually works once that history is available.',
            ];
        }

        if (
            str_contains($text, '429')
            || str_contains($text, 'rate limit')
            || str_contains($text, 'twelve data')
        ) {
            return [
                'code' => 'market_data',
                'summary' => 'Market data was temporarily unavailable, so Helmio could not finish the price history this review needs.',
            ];
        }

        if (
            str_contains($text, 'snaptrade')
            || str_contains($text, 'disabled')
            || str_contains($text, 'unauthorized')
            || str_contains($text, 'reconnect')
        ) {
            return [
                'code' => 'connection',
                'summary' => 'Helmio could not read the latest data from a brokerage connection. Reconnecting that institution lets the next review use fresh holdings.',
            ];
        }

        if (str_contains($text, 'no holdings') || str_contains($text, 'empty portfolio')) {
            return [
                'code' => 'missing_holdings',
                'summary' => 'The review stopped because Helmio did not have holdings to analyze.',
            ];
        }

        if ($this->looksTechnical($text)) {
            return [
                'code' => 'technical',
                'summary' => 'Helmio hit a technical problem while preparing the review. Your connection and saved data were not removed. You can try the review again.',
            ];
        }

        return [
            'code' => 'generic',
            'summary' => 'The review stopped during “'.$this->stepLabel($step).'”. Earlier results, if you have them, are still shown on the dashboard.',
        ];
    }

    /**
     * @param  Collection<int, InvestmentAccount>  $accounts
     * @param  Collection<int, BrokerageConnection>  $connections
     * @param  array{summary: string, code: string}  $cause
     * @return array<int, array{title: string, detail: string}>
     */
    private function issues(Collection $accounts, Collection $connections, array $cause): array
    {
        $issues = [];

        foreach ($connections as $connection) {
            $name = $connection->brokerage_name ?: 'A brokerage connection';

            if (in_array($connection->status, [
                BrokerageConnection::STATUS_DISABLED,
                BrokerageConnection::STATUS_DISCONNECTED,
                BrokerageConnection::STATUS_ERROR,
            ], true)) {
                $issues[] = [
                    'title' => $name.' needs attention',
                    'detail' => 'This connection is '.$connection->status.'. Helmio cannot refresh its accounts until it is reconnected.',
                ];
            } elseif ($connection->last_successful_sync_at === null) {
                $issues[] = [
                    'title' => $name.' has not synced',
                    'detail' => 'Helmio has not completed a successful sync for this connection.',
                ];
            } elseif ($connection->last_successful_sync_at->lt(now()->subDays(14))) {
                $issues[] = [
                    'title' => $name.' is out of date',
                    'detail' => 'The last successful sync was '.$connection->last_successful_sync_at->timezone(config('app.timezone'))->format('M j, Y').'.',
                ];
            }
        }

        foreach ($accounts as $account) {
            $holdings = (int) ($account->holdings_count ?? $account->currentHoldings()->count());
            $value = (float) $account->current_value;
            $synced = $account->last_synced_at ?? $account->provider_synced_at;

            if ($holdings === 0 && $value > 0) {
                $issues[] = [
                    'title' => $account->name.' has a balance but no holdings',
                    'detail' => 'Helmio can see a value of '.money($value).' but no positions. That often means a contract such as an annuity was not imported as a holding.',
                ];
            } elseif ($holdings === 0) {
                $issues[] = [
                    'title' => $account->name.' has no holdings',
                    'detail' => 'There are no positions on file for this account, so categories that need holdings could not be scored.',
                ];
            }

            if ($synced === null) {
                $issues[] = [
                    'title' => $account->name.' has never synced',
                    'detail' => 'Helmio does not have a sync time for this account.',
                ];
            } elseif ($synced->lt(now()->subDays(14))) {
                $issues[] = [
                    'title' => $account->name.' data is stale',
                    'detail' => 'Holdings were last updated '.$synced->timezone(config('app.timezone'))->format('M j, Y').'.',
                ];
            }
        }

        if ($issues === []) {
            $issues[] = [
                'title' => 'No single account was missing',
                'detail' => $cause['code'] === 'technical'
                    ? 'The failure was not tied to one account. Retry the review. If it fails again, reconnect the brokerage and try once more.'
                    : 'Helmio could not point to one missing account. The summary above is the best explanation from this attempt.',
            ];
        }

        return $issues;
    }

    /**
     * @param  Collection<int, BrokerageConnection>  $connections
     * @return array<int, array{label: string, route: string, description: string, method: string}>
     */
    private function actions(Collection $connections, bool $failed): array
    {
        $actions = [];

        if ($connections->contains(fn (BrokerageConnection $connection): bool => in_array($connection->status, [
            BrokerageConnection::STATUS_DISABLED,
            BrokerageConnection::STATUS_DISCONNECTED,
            BrokerageConnection::STATUS_ERROR,
        ], true))) {
            $actions[] = $this->action(
                'Reconnect a brokerage',
                'brokerage-connections.index',
                'Open the connection that needs a fresh login, then run the review again.',
            );
        }

        $actions[] = $this->action(
            'Review accounts',
            'accounts.index',
            'Check which accounts are connected and whether their holdings look complete.',
        );

        if ($failed) {
            $actions[] = [
                'label' => 'Try the review again',
                'route' => 'dashboard.review-retry',
                'description' => 'Queue a new review using the accounts and holdings already saved.',
                'method' => 'post',
            ];
        }

        return $actions;
    }

    /**
     * @return array{label: string, route: string, description: string, method: string}
     */
    private function action(string $label, string $route, string $description): array
    {
        return [
            'label' => $label,
            'route' => $route,
            'description' => $description,
            'method' => 'get',
        ];
    }

    private function stepLabel(string $step): string
    {
        $step = strtolower($step);

        return match (true) {
            str_contains($step, 'sync'), str_contains($step, 'brokerage'), str_contains($step, 'holding') => 'Syncing investments',
            str_contains($step, 'price'), str_contains($step, 'market') => 'Gathering market history',
            str_contains($step, 'valuation'), str_contains($step, 'history') => 'Building portfolio history',
            str_contains($step, 'analytic'), str_contains($step, 'helm'), str_contains($step, 'score') => 'Calculating the Helm Score',
            $step === 'failed' => 'Finishing the review',
            default => 'Starting the review',
        };
    }

    private function looksTechnical(string $text): bool
    {
        if ($text === '') {
            return false;
        }

        return str_contains($text, 'sql')
            || str_contains($text, 'exception')
            || str_contains($text, 'stack')
            || str_contains($text, 'vendor/')
            || str_contains($text, 'syntax error')
            || str_contains($text, 'undefined ')
            || str_contains($text, 'app/');
    }
}
