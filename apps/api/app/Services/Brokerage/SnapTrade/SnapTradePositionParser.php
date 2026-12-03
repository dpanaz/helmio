<?php

namespace App\Services\Brokerage\SnapTrade;

use App\Data\Brokerage\BrokeragePositionData;
use App\Support\SecurityLabel;

/**
 * Turns one SnapTrade position payload into Helmio position data.
 *
 * Supports the current instrument.kind shape and the older nested
 * symbol.symbol shape. Positions without a ticker, including annuity
 * contracts, are kept when a name or value is present.
 */
class SnapTradePositionParser
{
    public function __construct(
        private readonly SnapTradeSecurityNormalizer $types,
    ) {}

    /**
     * @param  array<string, mixed>  $position
     */
    public function parse(
        array $position,
        string $providerAccountId,
        int $index,
    ): BrokeragePositionData {
        $instrument = $this->instrument($position);

        $kind = $this->string(
            data_get($instrument, 'kind')
            ?? data_get($instrument, 'type.code')
            ?? data_get($position, 'symbol.symbol.type.code')
            ?? data_get($position, 'symbol.type.code'),
        );

        $typeDescription = $this->string(
            data_get($instrument, 'type.description')
            ?? data_get($position, 'symbol.symbol.type.description')
            ?? data_get($position, 'symbol.type.description')
            ?? data_get($instrument, 'type'),
        );

        $name = $this->string(
            data_get($instrument, 'description')
            ?? data_get($instrument, 'name')
            ?? data_get($position, 'symbol.description')
            ?? data_get($position, 'description')
            ?? data_get($position, 'name'),
        );

        $symbol = $this->preferredSymbol([
            data_get($instrument, 'raw_symbol'),
            data_get($position, 'symbol.symbol.raw_symbol'),
            data_get($position, 'symbol.raw_symbol'),
            data_get($instrument, 'symbol'),
            data_get($position, 'symbol.symbol.symbol'),
        ]);

        $cashEquivalent = (bool) (
            data_get($position, 'cash_equivalent')
            ?? data_get($position, 'cashEquivalent')
            ?? false
        );

        $securityType = $this->types->normalize(
            $kind,
            is_string($typeDescription) ? $typeDescription : null,
            $name,
            $cashEquivalent,
        );

        if ($name === null) {
            $name = $symbol ?? ($securityType === 'annuity' ? 'Annuity' : 'Unknown Security');
        }

        $instrumentId = $this->string(
            data_get($instrument, 'id')
            ?? data_get($position, 'symbol.symbol.id')
            ?? data_get($position, 'universal_symbol_id')
            ?? data_get($position, 'symbol.id'),
        );

        $quantity = $this->float(
            data_get($position, 'units')
            ?? data_get($position, 'quantity')
            ?? data_get($position, 'fractional_units'),
        );

        $price = $this->nullableFloat(
            data_get($position, 'price')
            ?? data_get($position, 'market_price')
            ?? data_get($position, 'last_price'),
        );

        $marketValue = $this->nullableFloat(
            data_get($position, 'market_value')
            ?? data_get($position, 'marketValue')
            ?? data_get($position, 'value')
            ?? data_get($position, 'current_value'),
        );

        if ($marketValue === null) {
            $lots = data_get($position, 'tax_lots');
            if (is_array($lots)) {
                $lotValue = 0.0;
                $found = false;
                foreach ($lots as $lot) {
                    if (! is_array($lot)) {
                        continue;
                    }
                    $current = $this->nullableFloat(
                        $lot['current_value'] ?? $lot['market_value'] ?? null,
                    );
                    if ($current !== null) {
                        $lotValue += $current;
                        $found = true;
                    }
                }
                if ($found) {
                    $marketValue = $lotValue;
                }
            }
        }

        if ($marketValue === null && $price !== null) {
            $marketValue = $quantity * $price;
        }

        $marketValue ??= 0.0;

        if ($securityType === 'annuity' && $quantity <= 0 && $marketValue > 0) {
            $quantity = 1.0;
        }

        if ($price === null && $quantity > 0 && $marketValue > 0) {
            $price = $marketValue / $quantity;
        }

        $positionId = $this->string(data_get($position, 'id'))
            ?: hash('sha256', implode('|', [
                $providerAccountId,
                $instrumentId ?? $symbol ?? $name,
                (string) $index,
            ]));

        return new BrokeragePositionData(
            providerPositionId: $positionId,
            providerSecurityId: $instrumentId,
            symbol: $symbol,
            name: $name,
            securityType: $securityType,
            assetClass: $securityType === 'annuity'
                ? 'Annuity'
                : $this->string(
                    data_get($instrument, 'asset_class')
                    ?? data_get($position, 'asset_class'),
                ),
            sector: $this->string(
                data_get($instrument, 'sector')
                ?? data_get($position, 'sector'),
            ),
            quantity: $quantity,
            price: $price,
            marketValue: $marketValue,
            costBasis: $this->costBasis($position, $quantity, $price),
            expenseRatio: $this->nullableFloat(
                data_get($instrument, 'expense_ratio')
                ?? data_get($position, 'expense_ratio'),
            ),
            metadata: $position,
        );
    }

    /**
     * @param  array<string, mixed>  $position
     * @return array<string, mixed>
     */
    private function instrument(array $position): array
    {
        $instrument = data_get($position, 'instrument');
        if (is_array($instrument) && $instrument !== []) {
            return $instrument;
        }

        $nested = data_get($position, 'symbol.symbol');
        if (is_array($nested) && $nested !== []) {
            return $nested;
        }

        $symbol = data_get($position, 'symbol');
        if (is_array($symbol)) {
            return $symbol;
        }

        return [];
    }

    /**
     * @param  array<string, mixed>  $position
     */
    private function costBasis(array $position, float $quantity, ?float $price): ?float
    {
        $explicitTotal = $this->nullableFloat(
            data_get($position, 'total_cost_basis'),
        );

        if ($explicitTotal !== null) {
            return $explicitTotal;
        }

        $average = $this->nullableFloat(
            data_get($position, 'average_purchase_price')
            ?? data_get($position, 'average_price'),
        );

        if ($average !== null) {
            return $average * $quantity;
        }

        $raw = $this->nullableFloat(data_get($position, 'cost_basis'));

        if ($raw === null) {
            return null;
        }

        // Current SnapTrade positions report cost_basis per unit, beside price.
        $usesInstrumentKind = is_array(data_get($position, 'instrument'))
            && isset($position['instrument']['kind']);

        if (
            $usesInstrumentKind
            && $quantity > 1
            && $price !== null
            && $price > 0
            && abs($raw - $price) / $price < 0.75
        ) {
            return $raw * $quantity;
        }

        return $raw;
    }

    /**
     * @param array<int, mixed> $candidates
     */
    private function preferredSymbol(array $candidates): ?string
    {
        $symbols = [];
        foreach ($candidates as $candidate) {
            $symbol = $this->string($candidate);
            if ($symbol === null) {
                continue;
            }
            $symbols[] = $symbol;
            if (! SecurityLabel::looksLikeIdentifier($symbol)) {
                return $symbol;
            }
        }

        return $symbols[0] ?? null;
    }

    private function string(mixed $value): ?string
    {
        if ($value === null || is_array($value) || is_object($value)) {
            return null;
        }

        $value = trim((string) $value);

        return $value !== '' ? $value : null;
    }

    private function float(mixed $value): float
    {
        return $this->nullableFloat($value) ?? 0.0;
    }

    private function nullableFloat(mixed $value): ?float
    {
        if (is_array($value)) {
            $value = $value['amount'] ?? $value['value'] ?? null;
        }

        return is_numeric($value) ? (float) $value : null;
    }
}
