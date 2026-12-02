<?php

namespace App\Support;

class ScoreBand
{
    /**
     * The same words Helmio uses everywhere a customer sees a score.
     */
    public static function label(int|float|null $score): string
    {
        if ($score === null) {
            return 'Not assessed';
        }

        return match (true) {
            $score >= 90 => 'Excellent',
            $score >= 80 => 'Very good',
            $score >= 70 => 'Good',
            $score >= 60 => 'Fair',
            $score >= 40 => 'Needs attention',
            default => 'Action recommended',
        };
    }

    public static function color(int|float|null $score): string
    {
        if ($score === null) {
            return '#64748b';
        }

        return match (true) {
            $score >= 80 => '#22c55e',
            $score >= 70 => '#3b82f6',
            $score >= 60 => '#f59e0b',
            $score >= 40 => '#f97316',
            default => '#ef4444',
        };
    }

    public static function categoryName(string $key): string
    {
        return match ($key) {
            'cost' => 'Costs',
            'diversification' => 'Mix of investments',
            'performance' => 'Results',
            'risk' => 'Risk',
            'trading' => 'Trading',
            'cash' => 'Uninvested cash',
            'tax' => 'Taxes',
            default => (string) str($key)->replace('_', ' ')->title(),
        };
    }
}
