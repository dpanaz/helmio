<?php

namespace Tests\Unit;

use App\Services\Dashboard\AllocationDonut;
use PHPUnit\Framework\TestCase;

class AllocationDonutTest extends TestCase
{
    public function test_it_turns_the_asset_mix_into_slices_that_sum_to_100(): void
    {
        $chart = (new AllocationDonut)->fromMix([
            ['label' => 'Us Equity', 'weight' => 0.6547, 'value' => 327350],
            ['label' => 'Allocation', 'weight' => 0.148, 'value' => 74000],
            ['label' => 'Bonds', 'weight' => 0.1, 'value' => 50000],
            ['label' => 'Cash', 'weight' => 0.0973, 'value' => 48650],
        ], 7);

        $this->assertFalse($chart['empty']);
        $this->assertSame([65, 15, 10, 10], array_column($chart['slices'], 'percent'));
        $this->assertSame(100, array_sum(array_column($chart['slices'], 'percent')));
        $this->assertSame('65%', $chart['center']['value']);
        $this->assertSame('Us Equity', $chart['center']['caption']);
        $this->assertSame('7 holdings', $chart['center']['detail']);
        $this->assertSame('#60a5fa', $chart['slices'][0]['color']);
        $this->assertStringContainsString('$327,350.00', $chart['slices'][0]['detail']);
        $this->assertStringContainsString('Largest allocation is Us Equity at 65%', $chart['summary']);

        preg_match('/^M ([0-9.]+) ([0-9.]+)/', $chart['slices'][0]['path'], $start);
        $this->assertEqualsWithDelta(100, (float) $start[1], 4);
        $this->assertLessThan(20, (float) $start[2]);
    }

    public function test_a_single_slice_is_a_full_ring(): void
    {
        $chart = (new AllocationDonut)->fromMix([
            ['label' => 'Bonds', 'weight' => 1, 'value' => 1000],
        ], 1);

        $this->assertSame('100%', $chart['center']['value']);
        $this->assertSame('1 holding', $chart['center']['detail']);
        $this->assertSame(2, substr_count($chart['slices'][0]['path'], 'A 86 86'));
        $this->assertSame(2, substr_count($chart['slices'][0]['path'], 'A 56 56'));
        $this->assertStringEndsWith('Z', $chart['slices'][0]['path']);
    }

    public function test_blank_and_other_labels_use_the_muted_color(): void
    {
        $chart = (new AllocationDonut)->fromMix([
            ['label' => '  ', 'weight' => 0.4],
            ['label' => 'Other', 'weight' => 0.6],
        ]);

        $this->assertSame(['Unknown', 'Other'], array_column($chart['slices'], 'label'));
        $this->assertSame('#94a3b8', $chart['slices'][0]['color']);
        $this->assertSame('#94a3b8', $chart['slices'][1]['color']);
        $this->assertSame('', $chart['center']['detail']);
    }

    public function test_empty_or_non_positive_weights_have_an_empty_state(): void
    {
        $chart = (new AllocationDonut)->fromMix([
            ['label' => 'Cash', 'weight' => 0],
            ['label' => 'Bonds', 'weight' => -1],
        ]);

        $this->assertTrue($chart['empty']);
        $this->assertSame([], $chart['slices']);
        $this->assertSame('—', $chart['center']['value']);
        $this->assertSame('No mix yet', $chart['center']['caption']);
        $this->assertSame('No asset allocation is available yet.', $chart['summary']);
    }

    public function test_a_tiny_slice_still_shows_at_least_one_percent(): void
    {
        $chart = (new AllocationDonut)->fromMix([
            ['label' => 'Us Equity', 'weight' => 0.999],
            ['label' => 'Cash', 'weight' => 0.001],
        ]);

        $this->assertSame([99, 1], array_column($chart['slices'], 'percent'));
        $this->assertNotSame('', $chart['slices'][1]['path']);
    }
}
