<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\MonthlyAdvisorAuditNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MonthlyAdvisorAuditNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_pdf_renders_when_accounts_were_not_included_in_the_payload(): void
    {
        $html = view('audit.report-pdf', [
            'audit' => [
                'audit_grade' => 'N/A',
                'audit_score' => null,
                'issue_count' => 0,
                'annual_cost' => 0,
                'category_scores' => [],
            ],
            'generatedAt' => now(),
        ])->render();

        $this->assertStringContainsString('No investment accounts were available.', $html);
        $this->assertStringContainsString('Investor', $html);
        $this->assertStringContainsString('Across', $html);
    }

    public function test_monthly_audit_mail_renders_for_a_user_with_no_accounts(): void
    {
        $user = User::factory()->create(['name' => 'No Accounts']);

        $message = (new MonthlyAdvisorAuditNotification([
            'audit' => [
                'audit_grade' => 'N/A',
                'audit_score' => null,
                'issue_count' => 0,
                'annual_cost' => 0,
                'potential_savings' => 0,
                'portfolio_value' => 0,
                'category_scores' => [],
            ],
            'generatedAt' => now(),
        ]))->toMail($user);

        $this->assertSame(
            'Your monthly Helmio Advisor Audit — N/A',
            $message->subject,
        );
        $this->assertNotSame('', $message->rawAttachments[0]['data'] ?? '');
    }
}
