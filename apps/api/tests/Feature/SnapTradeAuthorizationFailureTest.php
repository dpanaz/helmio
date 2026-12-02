<?php

namespace Tests\Feature;

use App\Contracts\Brokerage\BrokerageProviderInterface;
use App\Data\Brokerage\BrokerageAccountData;
use App\Jobs\SyncBrokerageConnection;
use App\Models\BrokerageConnection;
use App\Models\BrokerageProviderUser;
use App\Models\BrokerageSyncRun;
use App\Models\User;
use App\Services\Analytics\Pipeline\PortfolioAnalyticsDispatcher;
use App\Services\Brokerage\BrokerageProviderManager;
use App\Services\Brokerage\BrokerageSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class SnapTradeAuthorizationFailureTest extends TestCase
{
    use RefreshDatabase;

    public function test_positions_401_requires_reauthorization_and_is_not_retried(): void
    {
        $user = User::factory()->create();
        $connection = $this->connection($user, 'auth-1');

        $provider = Mockery::mock(BrokerageProviderInterface::class);
        $provider->shouldReceive('providerName')->andReturn('snaptrade');
        $provider->shouldReceive('getAccounts')->once()->andReturn(collect([
            new BrokerageAccountData(
                'acct-1',
                'Brokerage',
                'Fidelity',
                'individual',
                '1234',
                100,
                0,
            ),
        ]));
        $provider->shouldReceive('getPositions')->once()->andThrow(new RuntimeException(
            '[401] Client error: GET https://api.snaptrade.com/accounts/acct-1/positions/all?userSecret=secret resulted in a 401 Unauthorized response',
            401,
        ));
        $provider->shouldReceive('getTransactions')->never();

        app(BrokerageProviderManager::class)->register($provider);

        $stats = app(BrokerageSyncService::class)->sync(
            $connection,
            'webhook:account_holdings_updated',
        );

        $this->assertSame(0, $stats['positions']);
        $connection->refresh();
        $this->assertSame(
            BrokerageConnection::STATUS_REAUTHORIZATION_REQUIRED,
            $connection->status,
        );
        $this->assertTrue($connection->needsReauthorization());
        $this->assertStringContainsString('reauthorized', $connection->last_error);

        $run = BrokerageSyncRun::query()->first();
        $this->assertNotNull($run);
        $this->assertSame(BrokerageSyncRun::STATUS_FAILED, $run->status);
        $this->assertStringNotContainsString('secret', (string) $run->error_message);
        $this->assertDatabaseCount('notifications', 1);

        app(BrokerageSyncService::class)->sync(
            $connection->fresh(),
            'webhook:account_holdings_updated',
        );

        $this->assertDatabaseCount('brokerage_sync_runs', 1);
        $this->assertDatabaseCount('notifications', 1);
    }

    public function test_refresh_401_stops_the_sync_job_without_throwing(): void
    {
        $user = User::factory()->create();
        $connection = $this->connection($user, 'auth-2');

        $provider = Mockery::mock(BrokerageProviderInterface::class);
        $provider->shouldReceive('providerName')->andReturn('snaptrade');
        $provider->shouldReceive('requestRefresh')->once()->andThrow(new RuntimeException(
            '[401] Client error: GET https://api.snaptrade.com/authorizations/auth-2 resulted in a 401 Unauthorized response',
            401,
        ));
        app(BrokerageProviderManager::class)->register($provider);

        (new SyncBrokerageConnection($connection->id, 'scheduled'))->handle(
            app(BrokerageProviderManager::class),
            app(BrokerageSyncService::class),
            app(PortfolioAnalyticsDispatcher::class),
        );

        $this->assertSame(
            BrokerageConnection::STATUS_REAUTHORIZATION_REQUIRED,
            $connection->fresh()->status,
        );
    }

    public function test_webhook_does_not_dispatch_analytics_after_reauthorization(): void
    {
        $user = User::factory()->create();
        $connection = $this->connection($user, 'auth-3');
        $connection->update([
            'status' => BrokerageConnection::STATUS_REAUTHORIZATION_REQUIRED,
            'metadata' => ['needs_reauthorization' => true],
        ]);
        BrokerageProviderUser::query()->create([
            'user_id' => $user->id,
            'provider' => 'snaptrade',
            'provider_user_id' => 'snap-user',
            'provider_user_secret' => 'secret',
        ]);

        $dispatcher = Mockery::mock(PortfolioAnalyticsDispatcher::class);
        $dispatcher->shouldReceive('dispatch')->never();
        $this->instance(PortfolioAnalyticsDispatcher::class, $dispatcher);

        $provider = Mockery::mock(BrokerageProviderInterface::class);
        $provider->shouldReceive('providerName')->andReturn('snaptrade');
        $provider->shouldReceive('getAccounts')->never();
        app(BrokerageProviderManager::class)->register($provider);

        (new \App\Jobs\ProcessSnapTradeWebhook([
            'eventType' => 'ACCOUNT_HOLDINGS_UPDATED',
            'userId' => 'snap-user',
            'brokerageAuthorizationId' => 'auth-3',
        ]))->handle(
            app(BrokerageSyncService::class),
            $dispatcher,
            app(BrokerageProviderManager::class),
        );

        $this->assertDatabaseCount('brokerage_sync_runs', 0);
    }

    private function connection(User $user, string $authorizationId): BrokerageConnection
    {
        return BrokerageConnection::query()->create([
            'user_id' => $user->id,
            'provider' => 'snaptrade',
            'provider_connection_id' => $authorizationId,
            'brokerage_name' => 'Fidelity',
            'status' => BrokerageConnection::STATUS_ACTIVE,
            'read_only' => true,
        ]);
    }
}
