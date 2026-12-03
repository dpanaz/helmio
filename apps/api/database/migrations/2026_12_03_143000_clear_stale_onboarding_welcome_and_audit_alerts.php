<?php

use App\Models\SupportConversation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $welcomeIds = DB::table('support_conversations')
            ->where('subject', 'Welcome to Helmio')
            ->where('status', SupportConversation::STATUS_WAITING_CUSTOMER)
            ->whereNotExists(function ($query): void {
                $query->selectRaw('1')
                    ->from('support_messages')
                    ->whereColumn('support_messages.support_conversation_id', 'support_conversations.id')
                    ->where('support_messages.sender_type', 'customer');
            })
            ->pluck('id');

        if ($welcomeIds->isNotEmpty()) {
            DB::table('support_conversations')
                ->whereIn('id', $welcomeIds)
                ->update([
                    'status' => SupportConversation::STATUS_RESOLVED,
                    'customer_last_read_at' => now(),
                    'resolved_at' => now(),
                    'updated_at' => now(),
                ]);
        }

        DB::table('notifications')
            ->whereNull('read_at')
            ->where('notifiable_type', 'App\\Models\\User')
            ->where('data', 'like', '%advisor_audit_completed%')
            ->where('data', 'like', '%more portfolio data is needed%')
            ->whereNotExists(function ($query): void {
                $query->selectRaw('1')
                    ->from('investment_accounts')
                    ->whereColumn('investment_accounts.user_id', 'notifications.notifiable_id');
            })
            ->update([
                'read_at' => now(),
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        // The previous waiting and unread state cannot be restored safely.
    }
};
