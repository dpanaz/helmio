<?php

namespace Tests\Unit;

use App\Support\ScoreBand;
use PHPUnit\Framework\TestCase;

class ScoreBandTest extends TestCase
{
    public function test_customer_facing_words_match_one_scale(): void
    {
        $this->assertSame('Excellent', ScoreBand::label(92));
        $this->assertSame('Very good', ScoreBand::label(84));
        $this->assertSame('Good', ScoreBand::label(74));
        $this->assertSame('Fair', ScoreBand::label(65));
        $this->assertSame('Needs attention', ScoreBand::label(48));
        $this->assertSame('Action recommended', ScoreBand::label(20));
        $this->assertSame('Not assessed', ScoreBand::label(null));
        $this->assertSame('Uninvested cash', ScoreBand::categoryName('cash'));
        $this->assertSame('Mix of investments', ScoreBand::categoryName('diversification'));
    }
}
