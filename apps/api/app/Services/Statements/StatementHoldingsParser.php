<?php

namespace App\Services\Statements;

/**
 * Deterministic reading of a brokerage statement once it is plain text.
 * Rows use the form: SYMBOL | Name | Quantity | Value | Account type.
 */
class StatementHoldingsParser
{
    /**
     * @return array<int, array{symbol: ?string, name: string, quantity: float, value: float, account_type: string}>
     */
    public function parse(string $text): array
    {
        $rows = [];

        foreach (preg_split('/\R/u', $text) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with(strtolower($line), 'symbol')) {
                continue;
            }

            $parts = array_map('trim', explode('|', $line));
            if (count($parts) < 4) {
                continue;
            }

            $symbol = $this->symbol($parts[0]);
            $name = $parts[1];
            $quantity = $this->number($parts[2]);
            $value = $this->number($parts[3]);
            $accountType = $this->accountType($parts[4] ?? 'taxable');

            if ($name === '' || $quantity === null || $value === null || $value < 0) {
                continue;
            }

            $rows[] = [
                'symbol' => $symbol,
                'name' => $name,
                'quantity' => $quantity,
                'value' => $value,
                'account_type' => $accountType,
            ];
        }

        return $rows;
    }

    private function symbol(string $value): ?string
    {
        $value = strtoupper(trim($value));

        if ($value === '' || $value === 'N/A' || $value === 'NONE') {
            return null;
        }

        return preg_match('/^[A-Z0-9.\-]{1,12}$/', $value) === 1 ? $value : null;
    }

    private function number(string $value): ?float
    {
        $value = str_replace(['$', ',', ' '], '', $value);

        return is_numeric($value) ? (float) $value : null;
    }

    private function accountType(string $value): string
    {
        $value = strtolower($value);

        return match (true) {
            str_contains($value, 'roth') => 'roth_ira',
            str_contains($value, 'ira') => 'traditional_ira',
            str_contains($value, '401') => '401k',
            str_contains($value, 'annuity') => 'annuity',
            default => 'individual',
        };
    }
}
