<?php

namespace App\Notifications;

use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;

class MonthlyAdvisorAuditNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param array<string, mixed> $reportData
     */
    public function __construct(
        private readonly array $reportData,
    ) {
        $this->afterCommit();
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(
        object $notifiable,
    ): MailMessage {
        $viewData = $this->viewData($notifiable);
        $audit = $viewData['audit'];
        $generatedAt = $viewData['generatedAt'];

        $pdf = Pdf::loadView(
            'audit.report-pdf',
            $viewData,
        )
            ->setPaper('letter', 'portrait')
            ->output();

        return (new MailMessage)
            ->subject(
                'Your monthly Helmio Advisor Audit — '
                .$audit['audit_grade']
            )
            ->greeting(
                'Hello '.$notifiable->name.','
            )
            ->line(
                'Your monthly Advisor Audit has been calculated.'
            )
            ->line(
                sprintf(
                    'Current grade: %s (%s/100).',
                    $audit['audit_grade'],
                    $audit['audit_score'] ?? 'Not available',
                ),
            )
            ->line(
                sprintf(
                    'Review items: %d. Estimated annual cost: $%s.',
                    $audit['issue_count'],
                    number_format(
                        $audit['annual_cost'],
                        2,
                    ),
                ),
            )
            ->action(
                'Open Advisor Audit',
                route('advisor-audit.index'),
            )
            ->line(
                'Your complete PDF report is attached.'
            )
            ->attachData(
                $pdf,
                sprintf(
                    'helmio-advisor-audit-%s.pdf',
                    $generatedAt->format('Y-m-d'),
                ),
                [
                    'mime' => 'application/pdf',
                ],
            );
    }

    /**
     * Queued monthly audits have been stored without an accounts collection.
     * Load the user's accounts at render time, including the empty case,
     * so the PDF does not crash on an undefined $accounts variable.
     *
     * @return array<string, mixed>
     */
    private function viewData(object $notifiable): array
    {
        $data = $this->reportData;

        if (
            ! isset($data['user'])
            && $notifiable instanceof User
        ) {
            $data['user'] = $notifiable;
        }

        if (
            ! array_key_exists('accounts', $data)
            || $data['accounts'] === null
        ) {
            $user = $data['user'] ?? null;

            $data['accounts'] = $user instanceof User
                ? $user->investmentAccounts()
                    ->with('institution')
                    ->orderBy('name')
                    ->get()
                : new Collection;
        }

        $data['accounts'] = collect($data['accounts']);

        return $data;
    }
}
