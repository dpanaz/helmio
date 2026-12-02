<?php

namespace Tests\Feature;

use App\Models\BrokerageConnection;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerPreviewReadOnlyTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_preview_blocks_sync_with_a_clear_redirect_instead_of_405(): void
    {
        $this->withoutVite();

        $staff = User::factory()->create(['is_admin' => true]);
        $customer = User::factory()->create();
        $customer->forceFill(['onboarding_completed_at' => now()])->save();
        $customer->subscriptions()->create([
            'type' => 'default',
            'stripe_id' => 'sub_preview_sync_readonly',
            'stripe_status' => 'active',
        ]);

        $connection = BrokerageConnection::query()->create([
            'user_id' => $customer->id,
            'provider' => 'snaptrade',
            'brokerage_name' => 'Fidelity',
            'status' => BrokerageConnection::STATUS_ACTIVE,
            'read_only' => true,
        ]);

        $syncUrl = route('brokerage-connections.sync', $connection);

        $this->actingAs($staff)
            ->withSession([
                'customer_preview.staff_user_id' => $staff->id,
                'customer_preview.customer_user_id' => $customer->id,
                'customer_preview.expires_at' => now()->addMinutes(10)->timestamp,
            ])
            ->from(route('brokerage-connections.index'))
            ->post($syncUrl)
            ->assertRedirect(route('brokerage-connections.index'))
            ->assertSessionHas(
                'error',
                'Customer preview is read-only. Exit the preview before refreshing account data or making other changes.',
            );
    }

    public function test_customer_preview_hides_sync_controls_on_brokerage_connections_page(): void
    {
        $this->withoutVite();

        $staff = User::factory()->create(['is_admin' => true]);
        $customer = User::factory()->create();
        $customer->forceFill(['onboarding_completed_at' => now()])->save();
        $customer->subscriptions()->create([
            'type' => 'default',
            'stripe_id' => 'sub_preview_sync_ui',
            'stripe_status' => 'active',
        ]);

        $connection = BrokerageConnection::query()->create([
            'user_id' => $customer->id,
            'provider' => 'snaptrade',
            'brokerage_name' => 'Fidelity',
            'status' => BrokerageConnection::STATUS_ACTIVE,
            'read_only' => true,
        ]);

        $this->actingAs($staff)
            ->withSession([
                'customer_preview.staff_user_id' => $staff->id,
                'customer_preview.customer_user_id' => $customer->id,
                'customer_preview.expires_at' => now()->addMinutes(10)->timestamp,
            ])
            ->get(route('brokerage-connections.index'))
            ->assertOk()
            ->assertSee('Sync and disconnect are disabled during read-only customer preview.')
            ->assertDontSee('>Sync Now</button>', false)
            ->assertDontSee(
                'action="'.route('brokerage-connections.sync', $connection).'"',
                false,
            );
    }
}
