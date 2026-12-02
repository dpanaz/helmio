<?php

namespace App\Services\Dashboard;

use App\Models\AiInsightRun;

/**
 * Three advisor questions for the dashboard. Completed review output is
 * used when it is still current. Otherwise the questions come from
 * findings, concentration, and cost already on the dashboard.
 */
class AdvisorQuestionSuggestions
{
    /**
     * @param  array<string, mixed>  $dashboard
     * @param  array<string, mixed>  $diversification
     * @return array<int, array{question: string, source: string}>
     */
    public function suggest(array $dashboard, array $diversification): array
    {
        $questions = [];

        $insight = $dashboard['latestAiInsight'] ?? null;
        $analysis = $dashboard['analysisRun'] ?? null;

        if ($this->insightIsCurrent($insight, $analysis)) {
            foreach ($this->fromInsight($insight) as $question) {
                $questions[] = ['question' => $question, 'source' => 'review'];
            }
        }

        foreach ($dashboard['openFindings'] ?? [] as $finding) {
            $text = trim((string) ($finding->recommendation ?: $finding->title));
            if ($text === '') {
                continue;
            }
            $questions[] = [
                'question' => $this->asQuestion($text),
                'source' => 'review',
            ];
        }

        $largest = $diversification['concentrations'][0] ?? null;
        if (is_array($largest) && ($largest['weight'] ?? 0) >= 0.15) {
            $questions[] = [
                'question' => 'Is it intentional that '.$largest['name'].' is about '.round($largest['weight'] * 100).'% of the portfolio?',
                'source' => 'portfolio',
            ];
        }

        $cost = data_get($dashboard, 'helm.categories.cost.score');
        if (is_numeric($cost) && (float) $cost < 70) {
            $questions[] = [
                'question' => 'What am I getting for the annual costs in this portfolio, and which fees are optional?',
                'source' => 'portfolio',
            ];
        }

        $mix = collect($diversification['mix'] ?? []);
        if ($mix->contains(fn (array $slice): bool => ($slice['label'] ?? '') === 'Annuities' && ($slice['weight'] ?? 0) > 0)) {
            $questions[] = [
                'question' => 'How do the annuity fees, surrender terms, and guarantees compare with the rest of the portfolio?',
                'source' => 'portfolio',
            ];
        }

        $cash = $mix->firstWhere('label', 'Cash');
        if (is_array($cash) && ($cash['weight'] ?? 0) >= 0.1) {
            $questions[] = [
                'question' => 'Is the cash balance part of the plan, or is it sitting uninvested?',
                'source' => 'portfolio',
            ];
        }

        foreach ([
            'Which holdings are doing the most work for the fees I pay?',
            'What would you change in the next 12 months, and what would you leave alone?',
            'Do these accounts still fit my timeline and the amount of risk I can live with?',
        ] as $fallback) {
            $questions[] = ['question' => $fallback, 'source' => 'portfolio'];
        }

        $unique = [];
        foreach ($questions as $question) {
            $key = strtolower($question['question']);
            if (isset($unique[$key])) {
                continue;
            }
            $unique[$key] = $question;
            if (count($unique) === 3) {
                break;
            }
        }

        return array_values($unique);
    }

    private function insightIsCurrent(mixed $insight, mixed $analysis): bool
    {
        if (! $insight instanceof AiInsightRun) {
            return false;
        }

        if ($insight->status !== AiInsightRun::STATUS_COMPLETED || $insight->is_stale) {
            return false;
        }

        if ($analysis !== null && $analysis->completed_at !== null && $insight->generated_at !== null) {
            return $insight->generated_at->gte($analysis->completed_at);
        }

        return true;
    }

    /**
     * @return array<int, string>
     */
    private function fromInsight(AiInsightRun $insight): array
    {
        $questions = [];

        foreach ($insight->priorities ?? [] as $priority) {
            $title = is_array($priority)
                ? (string) ($priority['title'] ?? $priority['question'] ?? '')
                : (string) $priority;

            $title = trim($title);
            if ($title !== '') {
                $questions[] = $this->asQuestion($title);
            }
        }

        return $questions;
    }

    private function asQuestion(string $text): string
    {
        $text = rtrim(trim($text), ". \t");

        if (str_ends_with($text, '?')) {
            return $text;
        }

        if (str_starts_with(strtolower($text), 'ask ')) {
            return $text.'?';
        }

        return 'What should we do about this: '.$text.'?';
    }
}
