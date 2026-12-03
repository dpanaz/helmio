<?php

namespace Tests\Feature;

use App\Models\SupportConversation;
use App\Models\User;
use App\Notifications\AdvisorAuditChangeNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class StaleOnboardingAlertCleanupTest extends TestCase
{
    use RefreshDatabase;

    public function test_backfill_clears_unanswered_welcome_tickets_and_empty_audit_alerts(): void
    {
        $waiting = User::factory()->create();
        $replied = User::factory()->create();
        $withAccount = User::factory()->create();
        $withAccount->investmentAccounts()->create([
            'name' => 'IRA',
            'account_type' => 'traditional_ira',
            'currency' => 'USD',
        ]);

        $staleWelcome = $this->welcome($waiting, SupportConversation::STATUS_WAITING_CUSTOMER);
        $answered = $this->welcome($replied, SupportConversation::STATUS_WAITING_CUSTOMER);
        $answered->messages()->create([
            'sender_type' => 'customer',
            'sender_user_id' => $replied->id,
            'body' => 'I have a question.',
            'is_internal' => false,
        ]);
        $realTicket = SupportConversation::query()->create([
            'user_id' => $waiting->id,
            'channel' => SupportConversation::CHANNEL_TICKET,
            'status' => SupportConversation::STATUS_WAITING_CUSTOMER,
            'priority' => 'normal',
            'subject' => 'Please call me',
            'last_message_at' => now(),
        ]);

        $emptyAudit = $this->auditAlert($waiting);
        $keptAudit = $this->auditAlert($withAccount);
        $otherAlert = $waiting->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => AdvisorAuditChangeNotification::class,
            'data' => ['type' => 'advisor_audit_completed', 'title' => 'Advisor Audit complete', 'message' => 'Your Advisor Audit score is 84 out of 100.'],
        ]);

        $migration = require database_path('migrations/2026_12_03_143000_clear_stale_onboarding_welcome_and_audit_alerts.php');
        $migration->up();

        $staleWelcome->refresh();
        $this->assertSame(SupportConversation::STATUS_RESOLVED, $staleWelcome->status);
        $this->assertNotNull($staleWelcome->customer_last_read_at);
        $this->assertNotNull($staleWelcome->resolved_at);
        $this->assertSame(SupportConversation::STATUS_WAITING_CUSTOMER, $answered->fresh()->status);
        $this->assertSame(SupportConversation::STATUS_WAITING_CUSTOMER, $realTicket->fresh()->status);
        $this->assertNotNull($emptyAudit->fresh()->read_at);
        $this->assertNull($keptAudit->fresh()->read_at);
        $this->assertNull($otherAlert->fresh()->read_at);
    }

    private function welcome(User $user, string $status): SupportConversation
    {
        $conversation = SupportConversation::query()->create([
            'user_id' => $user->id,
            'channel' => SupportConversation::CHANNEL_TICKET,
            'status' => $status,
            'priority' => 'normal',
            'subject' => 'Welcome to Helmio',
            'last_message_at' => now()->subDay(),
        ]);
        $conversation->messages()->create([
            'sender_type' => 'staff',
            'body' => 'Thank you for trusting Helmio.',
            'is_internal' => false,
        ]);

        return $conversation;
    }

    private function auditAlert(User $user): \Illuminate\Notifications\DatabaseNotification
    {
        return $user->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => AdvisorAuditChangeNotification::class,
            'data' => [
                'type' => 'advisor_audit_completed',
                'title' => 'Advisor Audit complete',
                'message' => 'Your Advisor Audit finished, but more portfolio data is needed for a complete score.',
            ],
        ]);
    }
}
