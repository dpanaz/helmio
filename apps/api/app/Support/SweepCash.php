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

        return self::looksLikeSweep($security->symbol, $security->name);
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
