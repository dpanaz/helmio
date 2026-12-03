<?php

namespace App\Support;

class SecurityLabel
{
    public static function display(?string $symbol, ?string $name, ?int $securityId = null): string
    {
        $symbol = trim((string) $symbol);
        $name = trim((string) $name);

        if ($symbol !== '' && ! self::looksLikeIdentifier($symbol)) {
            return $symbol;
        }

        if ($name !== '' && ! in_array(strtolower($name), ['unknown security', 'unknown'], true) && ! self::looksLikeIdentifier($name)) {
            return $name;
        }

        if ($symbol !== '') {
            return $symbol;
        }

        return $securityId ? 'Security #'.$securityId : 'Unknown security';
    }

    public static function looksLikeIdentifier(string $value): bool
    {
        return (bool) preg_match('/^(?=.*\d)[0-9A-Z]{8,9}$/', strtoupper(trim($value)));
    }
}
