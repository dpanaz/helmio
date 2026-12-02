<?php

namespace App\Support;

use Illuminate\Validation\Rules\Password;

class PasswordHint
{
    /**
     * Plain-language description of the password rule used at registration.
     */
    public static function text(): string
    {
        $rule = Password::defaults();

        if (! method_exists($rule, 'appliedRules')) {
            return 'Use at least 8 characters.';
        }

        /** @var array<string, mixed> $rules */
        $rules = $rule->appliedRules();
        $parts = [];
        $min = max(1, (int) ($rules['min'] ?? 8));
        $parts[] = 'at least '.$min.' '.($min === 1 ? 'character' : 'characters');

        if (! empty($rules['mixedCase'])) {
            $parts[] = 'uppercase and lowercase letters';
        } elseif (! empty($rules['letters'])) {
            $parts[] = 'a letter';
        }

        if (! empty($rules['numbers'])) {
            $parts[] = 'a number';
        }

        if (! empty($rules['symbols'])) {
            $parts[] = 'a symbol';
        }

        if (! empty($rules['uncompromised'])) {
            $parts[] = 'a password that has not appeared in a known data breach';
        }

        return 'Use '.implode(', ', $parts).'.';
    }
}
