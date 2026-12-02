<?php

namespace App\Services\Dashboard;

/**
 * SVG donut geometry for the dashboard asset-class mix.
 * Weights are not recalculated; this only turns the existing mix into slices.
 */
class AllocationDonut
{
    private const COLORS = [
        '#60a5fa',
        '#2dd4bf',
        '#fbbf24',
        '#a78bfa',
        '#fb7185',
        '#34d399',
        '#38bdf8',
        '#818cf8',
    ];

    private const UNKNOWN_COLOR = '#94a3b8';

    /**
     * @param  array<int, array<string, mixed>>  $mix
     * @return array{
     *     slices: array<int, array<string, mixed>>,
     *     center: array{value: string, caption: string, detail: string},
     *     summary: string,
     *     empty: bool
     * }
     */
    public function fromMix(array $mix, ?int $holdingCount = null): array
    {
        $rows = [];

        foreach ($mix as $slice) {
            $weight = (float) ($slice['weight'] ?? 0);
            if ($weight <= 0) {
                continue;
            }

            $label = trim((string) ($slice['label'] ?? ''));
            $rows[] = [
                'label' => $label === '' ? 'Unknown' : $label,
                'weight' => $weight,
                'value' => isset($slice['value']) ? (float) $slice['value'] : null,
            ];
        }

        if ($rows === []) {
            return [
                'slices' => [],
                'center' => [
                    'value' => '—',
                    'caption' => 'No mix yet',
                    'detail' => '',
                ],
                'summary' => 'No asset allocation is available yet.',
                'empty' => true,
            ];
        }

        $totalWeight = array_sum(array_column($rows, 'weight'));
        $percents = $this->displayPercents(array_column($rows, 'weight'), $totalWeight);
        $count = count($rows);
        $gap = $count > 1 ? 2.4 : 0.0;
        $cursor = -90.0;
        $slices = [];
        $colorIndex = 0;

        foreach ($rows as $index => $row) {
            $sweep = ($row['weight'] / $totalWeight) * 360.0;
            $useGap = $sweep > ($gap + 1.5) ? $gap : 0.0;
            $start = $cursor + ($useGap / 2);
            $end = $cursor + $sweep - ($useGap / 2);
            $muted = in_array(strtolower($row['label']), ['unknown', 'other'], true);
            $color = $muted
                ? self::UNKNOWN_COLOR
                : self::COLORS[$colorIndex % count(self::COLORS)];

            if (! $muted) {
                $colorIndex++;
            }

            $percent = $percents[$index];
            $amount = $row['value'] !== null
                ? '$'.number_format($row['value'], 2)
                : null;

            $slices[] = [
                'label' => $row['label'],
                'percent' => $percent,
                'percent_label' => $percent.'%',
                'amount' => $amount,
                'detail' => $percent.'%'.($amount !== null ? ' · '.$amount : ''),
                'color' => $color,
                'path' => $this->ringPath(100, 100, 86, 56, $start, $end),
            ];

            $cursor += $sweep;
        }

        $top = $slices[0];
        $detail = $holdingCount !== null && $holdingCount > 0
            ? $holdingCount.' '.($holdingCount === 1 ? 'holding' : 'holdings')
            : '';
        $labels = array_map(
            fn (array $slice): string => $slice['label'].' '.$slice['percent_label'],
            $slices,
        );

        return [
            'slices' => $slices,
            'center' => [
                'value' => $top['percent_label'],
                'caption' => $top['label'],
                'detail' => $detail,
            ],
            'summary' => trim(
                ($detail !== '' ? $detail.'. ' : '')
                .'Largest allocation is '.$top['label'].' at '.$top['percent_label'].'. '
                .implode(', ', $labels).'.'
            ),
            'empty' => false,
        ];
    }

    /**
     * Integer percents that sum to 100. A positive slice never displays as 0%.
     *
     * @param  array<int, float>  $weights
     * @return array<int, int>
     */
    private function displayPercents(array $weights, float $total): array
    {
        $raw = array_map(
            fn (float $weight): float => ($weight / $total) * 100,
            $weights,
        );
        $floors = array_map(
            fn (float $value): int => (int) floor($value + 1e-9),
            $raw,
        );
        $left = 100 - array_sum($floors);
        $order = array_keys($raw);
        usort($order, function (int $a, int $b) use ($raw, $floors): int {
            return ($raw[$b] - $floors[$b]) <=> ($raw[$a] - $floors[$a]);
        });

        foreach ($order as $index) {
            if ($left <= 0) {
                break;
            }

            $floors[$index]++;
            $left--;
        }

        for ($guard = 0; $guard < count($floors); $guard++) {
            $zeroIndex = null;
            foreach ($floors as $index => $percent) {
                if ($percent < 1) {
                    $zeroIndex = $index;
                    break;
                }
            }

            if ($zeroIndex === null) {
                break;
            }

            $donor = null;
            $donorValue = 1;
            foreach ($floors as $index => $percent) {
                if ($index !== $zeroIndex && $percent > $donorValue) {
                    $donor = $index;
                    $donorValue = $percent;
                }
            }

            if ($donor === null) {
                break;
            }

            $floors[$zeroIndex]++;
            $floors[$donor]--;
        }

        return $floors;
    }

    private function ringPath(
        float $cx,
        float $cy,
        float $outer,
        float $inner,
        float $start,
        float $end,
    ): string {
        if (($end - $start) >= 359.99) {
            return $this->fullRing($cx, $cy, $outer, $inner);
        }

        $large = ($end - $start) > 180 ? 1 : 0;
        [$outerStartX, $outerStartY] = $this->point($cx, $cy, $outer, $start);
        [$outerEndX, $outerEndY] = $this->point($cx, $cy, $outer, $end);
        [$innerStartX, $innerStartY] = $this->point($cx, $cy, $inner, $start);
        [$innerEndX, $innerEndY] = $this->point($cx, $cy, $inner, $end);

        return sprintf(
            'M %s %s A %s %s 0 %d 1 %s %s L %s %s A %s %s 0 %d 0 %s %s Z',
            $this->n($outerStartX),
            $this->n($outerStartY),
            $this->n($outer),
            $this->n($outer),
            $large,
            $this->n($outerEndX),
            $this->n($outerEndY),
            $this->n($innerEndX),
            $this->n($innerEndY),
            $this->n($inner),
            $this->n($inner),
            $large,
            $this->n($innerStartX),
            $this->n($innerStartY),
        );
    }

    private function fullRing(float $cx, float $cy, float $outer, float $inner): string
    {
        $outerRight = $this->n($cx + $outer);
        $outerLeft = $this->n($cx - $outer);
        $innerRight = $this->n($cx + $inner);
        $innerLeft = $this->n($cx - $inner);
        $y = $this->n($cy);
        $outerRadius = $this->n($outer);
        $innerRadius = $this->n($inner);

        return "M {$outerRight} {$y} A {$outerRadius} {$outerRadius} 0 1 1 {$outerLeft} {$y} "
            ."A {$outerRadius} {$outerRadius} 0 1 1 {$outerRight} {$y} "
            ."M {$innerRight} {$y} A {$innerRadius} {$innerRadius} 0 1 0 {$innerLeft} {$y} "
            ."A {$innerRadius} {$innerRadius} 0 1 0 {$innerRight} {$y} Z";
    }

    /**
     * @return array{0: float, 1: float}
     */
    private function point(float $cx, float $cy, float $radius, float $degrees): array
    {
        $radians = deg2rad($degrees);

        return [
            $cx + ($radius * cos($radians)),
            $cy + ($radius * sin($radians)),
        ];
    }

    private function n(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }
}
