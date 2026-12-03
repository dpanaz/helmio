<?php

namespace App\Console\Commands;

use App\Services\MarketData\DueHistoricalPriceBackfill;
use Illuminate\Console\Command;

class BackfillDueHistoricalPrices extends Command
{
    protected $signature = 'helmio:backfill-due-prices
        {--limit=15 : Maximum Twelve Data imports for this run}';

    protected $description = 'Import missing historical security prices for invested holdings, a few symbols at a time.';

    public function handle(DueHistoricalPriceBackfill $backfill): int
    {
        $result = $backfill->run((int) $this->option('limit'));

        $this->info(sprintf(
            'Imported %d symbols. Skipped %d. %d still due.%s',
            $result['imported'],
            $result['skipped'],
            $result['remaining'],
            $result['stopped_for_credits'] ? ' Stopped because Twelve Data credits are exhausted.' : '',
        ));

        return self::SUCCESS;
    }
}
