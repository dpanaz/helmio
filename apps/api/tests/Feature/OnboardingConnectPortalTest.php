<?php

namespace Tests\Feature;

use App\Contracts\Brokerage\BrokerageProviderInterface;
use App\Models\BrokerageConnection;
use App\Models\BrokerageProviderUser;
use App\Models\InvestorProfile;
use App\Models\User;
use App\Services\Brokerage\BrokerageProviderManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Tests\TestCase;

class OnboardingConnectPortalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config([
            'services.snaptrade.client_id' => 'test-client',
            'services.snaptrade.consumer_key' => 'test-key',
        ]);

        app(BrokerageProviderManager::class)->register(new class implements BrokerageProviderInterface
        {
            public function providerName(): string
            {
                return 'snaptrade';
            }

            public function registerUser(User $user): BrokerageProviderUser
            {
                return BrokerageProviderUser::query()->firstOrCreate(
                    ['user_id' => $user->id, 'provider' => 'snaptrade'],
                    ['provider_user_id' => 'helmio-user-'.$user->id, 'provider_user_secret' => 'secret', 'registered_at' => now()],
                );
            }

            public function createConnectionUrl(User $user, string $redirectUrl, ?string $brokerageSlug = null, ?BrokerageConnection $reconnect = null): string
            {
                return 'https://app.snaptrade.com/portal/session-test';
            }

            public function listConnections(User $user): Collection
            {
                return collect();
            }

            public function getAccounts(BrokerageConnection $connection): Collection
            {
                return collect();
            }

            public function getPositions(BrokerageConnection $connection, string $providerAccountId): Collection
            {
                return collect();
            }

            public function getTransactions(BrokerageConnection $connection, string $providerAccountId, ?string $cursor = null): Collection
            {
                return collect();
            }

            public function requestRefresh(BrokerageConnection $connection): void
            {
            }

            public function disconnect(BrokerageConnection $connection): void
            {
            }
        });
    }

    public function test_onboarding_form_opens_the_portal_without_a_connection_name(): void
    {
        $user = User::factory()->create();
        InvestorProfile::query()->create([
            'user_id' => $user->id,
            'primary_objective' => 'growth',
            'investment_experience' => 'beginner',
            'risk_tolerance' => 'moderate',
        ]);
        $user->brokerageConnections()->create([
            'provider' => 'snaptrade',
            'status' => BrokerageConnection::STATUS_PENDING,
            'read_only' => true,
        ]);

        $this->actingAs($user)
            ->post(route('brokerage-connections.connect'), [
                'provider' => 'snaptrade',
                'onboarding' => '1',
            ])
            ->assertOk()
            ->assertSee('Opening the secure connection portal')
            ->assertSee('https://app.snaptrade.com/portal/session-test', false);

        $this->assertSame(2, $user->brokerageConnections()->count());
        $this->assertDatabaseHas('brokerage_connections', [
            'user_id' => $user->id,
            'provider' => 'snaptrade',
            'brokerage_name' => 'Brokerage connection',
            'status' => BrokerageConnection::STATUS_PENDING,
        ]);
    }
}
