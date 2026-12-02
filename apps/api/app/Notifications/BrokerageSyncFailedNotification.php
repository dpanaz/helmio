<?php

namespace App\Notifications;

use App\Models\BrokerageConnection;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class BrokerageSyncFailedNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly BrokerageConnection $brokerageConnection,
        private readonly string $errorMessage,
    ) {
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        return [
            'event_key' => sprintf(
                'brokerage-sync-failed:%d:%s',
                $this->brokerageConnection->id,
                now()->format('Y-m-d-H'),
            ),

            'type' => 'brokerage_sync_failed',
            'severity' => 'high',
            'category' => 'brokerage',

            'title' => 'Brokerage synchronization failed',

            'message' => sprintf(
                '%s could not be synchronized. %s',
                $this->brokerageConnection->brokerage_name
                    ?: str($this->brokerageConnection->provider)->title(),
                $this->errorMessage,
            ),

            'action_label' => 'Review connection',

            'action_url' => route(
                'brokerage-connections.index',
            ),

            'brokerage_connection_id' =>
                $this->brokerageConnection->id,

            'created_for_date' =>
                now()->toDateString(),
        ];
    }
}