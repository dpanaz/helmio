<?php

namespace App\Services\Dashboard;

use App\Models\Holding;
use App\Models\InvestmentAccount;
use App\Support\SecurityLabel;
use App\Support\SweepCash;
use Illuminate\Support\Collection;

/**
 * Compact diversification snapshot for the dashboard. It uses holdings
 * already loaded for the page and does not recalculate analytics.
 */
class DiversificationOverview
{
    /**
     * @param  Collection<int, InvestmentAccount>  $accounts
     * @return array<string, mixed>
     */
    public function fromAccounts(Collection $accounts): array
    {
        $slices = [];

        foreach ($accounts as $account) {
            $holdings = Holding::canonical(
                $account->relationLoaded('holdings')
                    ? $account->holdings
                    : $account->currentHoldings,
            );

            $latestDate = $holdings->max('as_of_date');
            if ($latestDate !== null) {
                $holdings = $holdings->filter(
                    fn ($holding): bool => $holding->as_of_date !== null
                        && $holding->as_of_date->equalTo($latestDate),
                );
            }

            $holdingValue = 0.0;

            foreach ($holdings as $holding) {
                $value = (float) $holding->market_value;
                if ($value <= 0) {
                    continue;
                }

                $holdingValue += $value;
                $security = $holding->security;
                $label = $this->assetLabel($security);

                $slices[] = [
                    'label' => $label,
                    'name' => SecurityLabel::display($security?->symbol, $security?->name, $security?->id),
                    'full_name' => $security?->name ?: ($security?->symbol ?: 'Unknown'),
                    'value' => $value,
                    'sector' => $security?->sector,
                    'geography' => $this->geography($security?->asset_class, $security?->category),
                ];
            }

            $cash = (float) $account->cash_value;
            if ($cash > 0 && ($holdingValue <= 0 || $cash < $holdingValue)) {
                $slices[] = [
                    'label' => 'Cash',
                    'name' => 'Cash',
                    'full_name' => 'Cash in '.$account->name,
                    'value' => $cash,
                    'sector' => null,
                    'geography' => null,
                ];
            }
        }

        $total = array_sum(array_column($slices, 'value'));

        if ($total <= 0) {
            return [
                'available' => false,
                'total' => 0,
                'holding_count' => 0,
                'mix' => [],
                'concentrations' => [],
                'top_sector' => null,
                'geography' => null,
                'takeaway' => 'Connect holdings to see how the portfolio is spread across asset classes.',
            ];
        }

        $mix = collect($slices)
            ->groupBy('label')
            ->map(fn (Collection $group, string $label): array => [
                'label' => $label,
                'value' => round($group->sum('value'), 2),
                'weight' => $group->sum('value') / $total,
            ])
            ->sortByDesc('value')
            ->values()
            ->all();

        $byName = collect($slices)
            ->groupBy(fn (array $slice): string => $slice['name'].'|'.$slice['full_name'])
            ->map(function (Collection $group): array {
                $first = $group->first();

                return [
                    'name' => $first['name'],
                    'full_name' => $first['full_name'],
                    'value' => round($group->sum('value'), 2),
                    'weight' => 0,
                ];
            })
            ->sortByDesc('value')
            ->take(3)
            ->values()
            ->map(function (array $row) use ($total): array {
                $row['weight'] = $row['value'] / $total;

                return $row;
            })
            ->all();

        $sectors = collect($slices)
            ->filter(fn (array $slice): bool => filled($slice['sector']))
            ->groupBy('sector')
            ->map(fn (Collection $group, string $sector): array => [
                'label' => $sector,
                'weight' => $group->sum('value') / $total,
            ])
            ->sortByDesc('weight')
            ->values();

        $geographies = collect($slices)
            ->filter(fn (array $slice): bool => filled($slice['geography']))
            ->groupBy('geography')
            ->map(fn (Collection $group, string $region): array => [
                'label' => $region,
                'weight' => $group->sum('value') / $total,
            ])
            ->sortByDesc('weight')
            ->values();

        $largestClass = $mix[0] ?? null;
        $largestPosition = $byName[0] ?? null;

        return [
            'available' => true,
            'total' => round($total, 2),
            'holding_count' => collect($slices)
                ->filter(fn (array $slice): bool => $slice['label'] !== 'Cash')
                ->count(),
            'mix' => $mix,
            'concentrations' => $byName,
            'top_sector' => $sectors->first(),
            'geography' => $geographies->first(),
            'geography_available' => $geographies->isNotEmpty(),
            'takeaway' => $this->takeaway($largestClass, $largestPosition, count($mix)),
        ];
    }

    private function assetLabel(mixed $security): string
    {
        $assetClass = is_object($security) ? $security->asset_class : null;
        $securityType = is_object($security) ? $security->security_type : null;
        $type = strtolower((string) $securityType);
        $asset = strtolower((string) $assetClass);

        if ($type === 'annuity' || str_contains($asset, 'annuity')) {
            return 'Annuities';
        }

        if ($type === 'cash' && (! is_object($security) || SweepCash::countsAsPortfolioCash($security))) {
            return 'Cash';
        }

        if ($type === 'cash') {
            $type = 'mutual_fund';
        }

        if (
            str_contains($asset, 'international')
            || str_contains($asset, 'global')
            || str_contains($asset, 'emerging')
        ) {
            return 'International';
        }

        if (str_contains($asset, 'fixed') || $type === 'bond' || str_contains($asset, 'bond')) {
            return 'Bonds';
        }

        if ($this->isDomesticOrUntaggedEquity($type, $asset)) {
            return 'Stocks and funds';
        }

        if ($type === 'etf' || $type === 'mutual_fund' || $type === 'stock' || str_contains($asset, 'equity')) {
            return filled($assetClass)
                ? $this->className((string) $assetClass)
                : 'Stocks and funds';
        }

        return filled($assetClass)
            ? $this->className((string) $assetClass)
            : 'Other';
    }

    /**
     * Provider asset classes such as "US Equity" are the same domestic
     * equity bucket as a fund whose asset class was left blank. Keeping
     * the raw string splits one book into "Us Equity" and "Stocks and funds".
     */
    private function isDomesticOrUntaggedEquity(string $type, string $asset): bool
    {
        $equityType = in_array($type, ['etf', 'mutual_fund', 'stock'], true);

        if ($asset === '') {
            return $equityType;
        }

        $normalized = str_replace(['_', '.'], [' ', ''], $asset);
        $normalized = trim((string) preg_replace('/\s+/', ' ', $normalized));

        return in_array($normalized, [
            'equity',
            'equities',
            'stock',
            'stocks',
            'us equity',
            'us equities',
            'us stock',
            'us stocks',
            'domestic equity',
            'united states equity',
        ], true);
    }

    private function className(string $assetClass): string
    {
        $label = str($assetClass)->replace('_', ' ')->title()->toString();

        return str_replace(['Us ', 'U.s. '], ['US ', 'U.S. '], $label);
    }

    private function geography(?string $assetClass, ?string $category): ?string
    {
        $text = strtolower(trim((string) $assetClass.' '.(string) $category));

        if ($text === '') {
            return null;
        }

        if (str_contains($text, 'international') || str_contains($text, 'global') || str_contains($text, 'ex-us') || str_contains($text, 'emerging')) {
            return 'International';
        }

        if (str_contains($text, 'us ') || str_contains($text, 'u.s.') || str_contains($text, 'united states') || $text === 'us equity' || str_contains($text, 'us_equity')) {
            return 'United States';
        }

        return null;
    }

    /**
     * @param  array<string, mixed>|null  $largestClass
     * @param  array<string, mixed>|null  $largestPosition
     */
    private function takeaway(?array $largestClass, ?array $largestPosition, int $classCount): string
    {
        if ($largestPosition === null || $largestClass === null) {
            return 'Holdings are on file, but Helmio could not summarize the mix yet.';
        }

        $positionShare = round($largestPosition['weight'] * 100);
        $classShare = round($largestClass['weight'] * 100);
        $name = $largestPosition['name'];

        if ($positionShare >= 25) {
            return $name.' is about '.$positionShare.'% of the portfolio, so results lean on that one position.';
        }

        if ($classShare >= 70 && $classCount > 1) {
            return 'About '.$classShare.'% sits in '.$largestClass['label'].'. The rest is spread across '.($classCount - 1).' other group'.($classCount - 1 === 1 ? '' : 's').'.';
        }

        if ($classCount <= 1) {
            return 'Everything currently on file is in '.$largestClass['label'].'.';
        }

        return 'The largest group is '.$largestClass['label'].' at about '.$classShare.'%, and no single holding is above '.$positionShare.'%.';
    }
}
