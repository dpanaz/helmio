<?php

namespace Tests\Feature;

use App\Jobs\BuildPortfolioAnalytics;
use App\Models\Holding;
use App\Models\InvestmentAccount;
use App\Models\StatementImport;
use App\Models\User;
use App\Services\Billing\SubscriptionAccessService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StatementImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Queue::fake();
        Storage::fake('local');
        $this->mock(SubscriptionAccessService::class, function ($mock): void {
            $mock->shouldReceive('hasPremiumAccess')->andReturn(true);
            $mock->shouldReceive('status')->andReturn(['has_access' => true]);
        });
    }

    public function test_only_a_pdf_within_the_size_limit_can_be_uploaded(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('statements.store'), [
                'statement' => UploadedFile::fake()->create('notes.txt', 20, 'text/plain'),
            ])
            ->assertSessionHasErrors('statement');

        $this->assertDatabaseCount('statement_imports', 0);
    }

    public function test_a_text_statement_is_shown_for_confirmation_and_then_reviewed(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('statements.store'), [
                'statement' => $this->pdfFile(),
            ])
            ->assertRedirect();

        $import = StatementImport::query()->where('user_id', $user->id)->first();
        $this->assertNotNull($import);
        $this->assertSame(StatementImport::STATUS_EXTRACTED, $import->status);
        $this->assertTrue(Storage::disk('local')->exists($import->storage_path));
        $this->assertStringStartsWith('statement-imports/'.$user->id.'/', $import->storage_path);
        $this->assertSame('AAPL', $import->extracted_holdings[0]['symbol']);

        $this->get(route('statements.show', $import))
            ->assertOk()
            ->assertSee('Apple Inc.')
            ->assertSee('Vanguard Total Bond Market ETF');

        $this->post(route('statements.confirm', $import), [
            'holdings' => [
                [
                    'include' => '1',
                    'symbol' => 'AAPL',
                    'name' => 'Apple Inc.',
                    'quantity' => '10',
                    'value' => '1900',
                    'account_type' => 'individual',
                ],
                [
                    'include' => '1',
                    'symbol' => 'BND',
                    'name' => 'Vanguard Total Bond Market ETF',
                    'quantity' => '20',
                    'value' => '1480',
                    'account_type' => 'traditional_ira',
                ],
            ],
        ])->assertRedirect(route('dashboard'));

        $this->assertSame(StatementImport::STATUS_CONFIRMED, $import->fresh()->status);
        $this->assertSame(2, InvestmentAccount::query()->where('user_id', $user->id)->count());
        $this->assertEquals(1900, (float) Holding::query()->whereHas('security', fn ($query) => $query->where('symbol', 'AAPL'))->value('market_value'));
        Queue::assertPushed(BuildPortfolioAnalytics::class);
    }

    public function test_another_customer_cannot_open_the_confirmation(): void
    {
        $owner = User::factory()->create();
        $import = StatementImport::query()->create([
            'user_id' => $owner->id,
            'original_filename' => 'statement.pdf',
            'storage_path' => 'statement-imports/'.$owner->id.'/secret.pdf',
            'file_size' => 10,
            'status' => StatementImport::STATUS_EXTRACTED,
            'extracted_holdings' => [],
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('statements.show', $import))
            ->assertForbidden();
    }

    public function test_an_unreadable_pdf_fails_without_exposing_a_stack_trace(): void
    {
        $user = User::factory()->create();
        $file = UploadedFile::fake()->createWithContent(
            'blank.pdf',
            "%PDF-1.4\n1 0 obj\n<< >>\nendobj\n%%EOF\n",
        );

        $this->actingAs($user)
            ->from(route('statements.create'))
            ->post(route('statements.store'), ['statement' => $file])
            ->assertRedirect(route('statements.create'))
            ->assertSessionHasErrors('statement');

        $import = StatementImport::query()->first();
        $this->assertSame(StatementImport::STATUS_FAILED, $import->status);
        $this->assertStringNotContainsString('Stack trace', (string) $import->error_message);
    }

    public function test_openai_holdings_are_used_when_that_provider_is_configured(): void
    {
        config([
            'ai.portfolio_chat_provider' => 'openai',
            'ai.openai.api_key' => 'test-key',
        ]);

        Http::fake([
            '*' => Http::response([
                'output' => [[
                    'content' => [[
                        'type' => 'output_text',
                        'text' => json_encode([
                            'holdings' => [[
                                'symbol' => null,
                                'name' => 'Pacific Life Annuity',
                                'quantity' => 1,
                                'value' => 50000,
                                'account_type' => 'annuity',
                            ]],
                        ]),
                    ]],
                ]],
            ]),
        ]);

        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('statements.store'), ['statement' => $this->pdfFile()])
            ->assertRedirect();

        $import = StatementImport::query()->first();
        $this->assertSame('Pacific Life Annuity', $import->extracted_holdings[0]['name']);
        $this->assertSame('annuity', $import->extracted_holdings[0]['account_type']);
    }

    private function pdfFile(): UploadedFile
    {
        $stream = "BT\n(AAPL | Apple Inc. | 10 | 1900.00 | Taxable) Tj\n(BND | Vanguard Total Bond Market ETF | 20 | 1480.00 | IRA) Tj\nET";
        $pdf = "%PDF-1.4\n1 0 obj\n<< /Length ".strlen($stream)." >>\nstream\n{$stream}\nendstream\nendobj\n%%EOF\n";

        return UploadedFile::fake()->createWithContent('brokerage-statement.pdf', $pdf);
    }
}
