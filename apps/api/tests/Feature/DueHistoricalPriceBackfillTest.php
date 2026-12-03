<?php

namespace Tests\Feature;

use App\Models\Holding;
use App\Models\Security;
use App\Models\SecurityPrice;
use App\Models\User;
use App\Services\MarketData\HistoricalSecurityPriceImporter;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class DueHistoricalPriceBackfillTest extends TestCase
{
    use RefreshDatabase;

    public function test_daily_backfill_imports_only_symbols_missing_price_history(): void
    {
        $user = User::factory()->create();
        $account = $user->investmentAccounts()->create([
            'name' => 'Brokerage',
            'account_type' => 'brokerage',
            'currency' => 'USD',
        ]);
        $covered = Security::query()->create([
            'symbol' => 'AAPL',
            'name' => 'Apple',
            'security_type' => 'stock',
        ]);
        $missing = Security::query()->create([
            'symbol' => 'VTSAX',
            'name' => 'Vanguard Total Stock Market',
            'security_type' => 'mutual_fund',
        ]);
        $cash = Security::query()->create([
            'symbol' => 'SPAXX',
            'name' => 'Cash',
            'security_type' => 'cash',
        ]);
        foreach ([$covered, $missing, $cash] as $security) {
            Holding::query()->create([
                'investment_account_id' => $account->id,
                'security_id' => $security->id,
                'provider_position_id' => 'pos-'.$security->symbol,
                'quantity' => 10,
                'as_of_date' => now()->toDateString(),
            ]);
        }
        SecurityPrice::query()->create([
            'security_id' => $covered->id,
            'price_date' => now()->subYear()->subDay()->toDateString(),
            'close_price' => 100,
        ]);
        SecurityPrice::query()->create([
            'security_id' => $covered->id,
            'price_date' => now()->toDateString(),
            'close_price' => 110,
        ]);

        $importer = Mockery::mock(HistoricalSecurityPriceImporter::class);
        $importer->shouldReceive('import')
            ->once()
            ->withArgs(fn (Security $security): bool => $security->is($missing))
            ->andReturn(['network' => true, 'status' => 'complete', 'imported' => 200]);
        $this->instance(HistoricalSecurityPriceImporter::class, $importer);

        $this->artisan('helmio:backfill-due-prices', ['--limit' => 15])
            ->expectsOutputToContain('Imported 1 symbols.')
            ->assertSuccessful();
    }

    public function test_backfill_is_scheduled_before_nightly_valuations(): void
    {
        $commands = collect(app(Schedule::class)->events())
            ->map(fn ($event): string => (string) $event->command);

        $price = $commands->search(fn (string $command): bool => str_contains($command, 'helmio:backfill-due-prices'));
        $valuations = $commands->search(fn (string $command): bool => str_contains($command, 'helmio:generate-valuations'));

        $this->assertNotFalse($price);
        $this->assertNotFalse($valuations);
        $this->assertLessThan($valuations, $price);
    }
}
