<?php

namespace Tests\Unit;

use App\Services\Brokerage\SnapTrade\SnapTradePositionParser;
use App\Services\Brokerage\SnapTrade\SnapTradeSecurityNormalizer;
use PHPUnit\Framework\TestCase;

class SnapTradeAnnuityPositionTest extends TestCase
{
    private SnapTradePositionParser $parser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->parser = new SnapTradePositionParser(new SnapTradeSecurityNormalizer);
    }

    public function test_annuity_description_is_not_classified_as_cash_or_a_mutual_fund(): void
    {
        $normalizer = new SnapTradeSecurityNormalizer;

        $this->assertSame('annuity', $normalizer->normalize('oef', 'Variable Annuity', 'Jackson Perspective II', true));
        $this->assertSame('annuity', $normalizer->normalize('ann', 'Annuity', null, false));
        $this->assertSame('cash', $normalizer->normalize('oef', 'Open Ended Fund', 'SPAXX', true));
        $this->assertSame('cash', $normalizer->normalize('cash', 'Cash', 'USD Cash', true));
        $this->assertSame('mutual_fund', $normalizer->normalize('oef', 'Open Ended Fund', 'Vanguard Total Stock Market', true));
    }

    public function test_symbol_less_annuity_position_keeps_its_name_and_value(): void
    {
        $position = $this->parser->parse([
            'symbol' => [
                'description' => 'Nationwide Destination B Variable Annuity',
                'symbol' => null,
                'local_id' => 'annuity-1',
            ],
            'units' => '1',
            'price' => null,
            'market_value' => [
                'amount' => '86420.55',
            ],
            'cash_equivalent' => true,
        ], 'account-1', 0);

        $this->assertSame('annuity', $position->securityType);
        $this->assertNull($position->symbol);
        $this->assertSame('Nationwide Destination B Variable Annuity', $position->name);
        $this->assertSame('Annuity', $position->assetClass);
        $this->assertEqualsWithDelta(86420.55, $position->marketValue, 0.001);
        $this->assertEqualsWithDelta(86420.55, $position->price, 0.001);
    }

    public function test_current_instrument_shape_reads_kind_units_and_price(): void
    {
        $position = $this->parser->parse([
            'instrument' => [
                'kind' => 'other',
                'id' => 'instrument-1',
                'symbol' => null,
                'description' => 'Pacific Life Fixed Annuity',
            ],
            'units' => '12.5',
            'price' => '1000.00',
            'cost_basis' => '980.00',
        ], 'account-1', 1);

        $this->assertSame('annuity', $position->securityType);
        $this->assertSame('instrument-1', $position->providerSecurityId);
        $this->assertEqualsWithDelta(12500.0, $position->marketValue, 0.001);
        $this->assertEqualsWithDelta(12250.0, $position->costBasis, 0.001);
    }

    public function test_stock_positions_still_map_from_the_nested_symbol_shape(): void
    {
        $position = $this->parser->parse([
            'symbol' => [
                'symbol' => [
                    'symbol' => 'AAPL',
                    'description' => 'Apple Inc.',
                    'type' => [
                        'code' => 'cs',
                        'description' => 'Common Stock',
                    ],
                ],
            ],
            'units' => 10,
            'price' => 190,
        ], 'account-1', 2);

        $this->assertSame('stock', $position->securityType);
        $this->assertSame('AAPL', $position->symbol);

        $cusip = $this->parser->parse([
            'symbol' => [
                'symbol' => [
                    'symbol' => '922908728',
                    'raw_symbol' => 'VTSAX',
                    'description' => 'Vanguard Total Stock Market',
                    'type' => ['code' => 'oef', 'description' => 'Open Ended Fund'],
                ],
            ],
            'units' => 10,
            'price' => 100,
        ], 'account-1', 3);

        $this->assertSame('VTSAX', $cusip->symbol);
        $this->assertSame('mutual_fund', $cusip->securityType);
        $this->assertSame('Apple Inc.', $position->name);
        $this->assertEqualsWithDelta(1900.0, $position->marketValue, 0.001);
    }
}
