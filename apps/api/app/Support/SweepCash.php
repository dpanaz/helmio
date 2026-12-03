<?php

namespace App\Support;

use App\Models\Security;

class SweepCash
{
    public static function countsAsPortfolioCash(?Security $security): bool
    {
        if ($security === null) {
            return false;
        }

        if (strtolower((string) $security->security_type) !== 'cash') {
            return false;
        }

        $symbol = strtoupper(trim((string) $security->symbol));
        $name = trim((string) $security->name);
        $text = strtolower($symbol.' '.$name);

        if (
            str_contains($text, 'money market')
            || str_contains($text, 'sweep')
            || str_contains($text, 'cash')
        ) {
            return true;
        }

        // A ticker stored with no fund name, such as SPAXX, is a sweep.
        // A ticker with a real fund name is an investment, even if an older
        // sync saved its type as cash.
        return $symbol !== ''
            && preg_match('/^[A-Z]{2,6}$/', $symbol)
            && ($name === '' || strcasecmp($name, $symbol) === 0);
    }

    public static function looksLikeSweep(?string $symbol, ?string $name): bool
    {
        $symbol = strtoupper(trim((string) $symbol));
        $name = strtolower(trim((string) $name));

        if (
            str_contains($name, 'money market')
            || str_contains($name, 'sweep')
            || str_contains($name, 'cash')
        ) {
            return true;
        }

        foreach ([$symbol, strtoupper($name)] as $token) {
            if ($token !== '' && preg_match('/^[A-Z]{2,6}$/', $token)) {
                return true;
            }
        }

        return false;
    }
}
