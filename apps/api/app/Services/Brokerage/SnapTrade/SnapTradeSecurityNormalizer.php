<?php

namespace App\Services\Brokerage\SnapTrade;

use App\Support\SweepCash;

/**
 * Maps SnapTrade instrument kinds and legacy type codes onto Helmio
 * security types. Annuity contracts are recognized before cash and
 * mutual-fund fallbacks so they are not dropped or relabeled.
 */
class SnapTradeSecurityNormalizer
{
    public function normalize(
        ?string $kindOrCode,
        ?string $typeDescription,
        ?string $name,
        bool $cashEquivalent,
    ): string {
        $kind = strtolower(trim((string) $kindOrCode));
        $description = strtolower(trim((string) $typeDescription));
        $label = strtolower(trim((string) $name));
        $text = trim($kind.' '.$description.' '.$label);

        if ($this->mentionsAnnuity($text)) {
            return 'annuity';
        }

        if ($kind === 'cash' || str_contains($description, 'cash')) {
            return 'cash';
        }

        // SnapTrade sets cash_equivalent on mutual funds, not only on sweeps.
        // A true flag means the brokerage also counts the position in cash,
        // which is right for SPAXX and wrong for a stock fund.
        if ($cashEquivalent && SweepCash::looksLikeSweep(null, $label !== '' ? $label : $name)) {
            return 'cash';
        }

        return match (true) {
            in_array($kind, ['et', 'etf'], true),
            str_contains($description, 'etf'),
            str_contains($description, 'exchange traded') => 'etf',

            in_array($kind, ['oef', 'mf', 'mutualfund', 'mutual_fund', 'cef'], true),
            str_contains($description, 'mutual fund'),
            str_contains($description, 'open ended fund'),
            str_contains($description, 'open-end fund'),
            str_contains($description, 'closed end'),
            str_contains($description, 'closed-end') => 'mutual_fund',

            $kind === 'option' || $kind === 'future_option',
            str_contains($description, 'option') => 'option',

            $kind === 'crypto' || str_contains($description, 'crypto'),
            str_contains($description, 'digital asset') => 'crypto',

            $kind === 'future' || str_contains($description, 'future') => 'future',

            $kind === 'bond' || $kind === 'bnd',
            str_contains($description, 'bond'),
            str_contains($description, 'fixed income') => 'bond',

            in_array($kind, ['stock', 'cs', 'preferred_stock', 'ps', 'adr', 'ad'], true),
            str_contains($description, 'stock'),
            str_contains($description, 'equity'),
            str_contains($description, 'adr') => 'stock',

            default => 'other',
        };
    }

    public function mentionsAnnuity(string $text): bool
    {
        return str_contains($text, 'annuity')
            || str_contains($text, 'annuities');
    }
}
