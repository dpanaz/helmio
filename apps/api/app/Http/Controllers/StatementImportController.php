<?php

namespace App\Http\Controllers;

use App\Models\Holding;
use App\Models\InvestmentAccount;
use App\Models\Security;
use App\Models\StatementImport;
use App\Services\Analytics\Pipeline\PortfolioAnalyticsDispatcher;
use App\Services\Billing\SubscriptionAccessService;
use App\Services\Statements\StatementExtractionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class StatementImportController extends Controller
{
    public function create(Request $request): View|RedirectResponse
    {
        if ($redirect = $this->ensureStatementAccess($request)) {
            return $redirect;
        }

        return view('statements.create');
    }

    public function store(
        Request $request,
        StatementExtractionService $extractor,
    ): RedirectResponse {
        if ($redirect = $this->ensureStatementAccess($request)) {
            return $redirect;
        }

        $validated = $request->validate([
            'statement' => ['required', 'file', 'mimes:pdf', 'max:10240'],
        ], [
            'statement.mimes' => 'Upload a PDF brokerage statement.',
            'statement.max' => 'The statement must be 10 MB or smaller.',
        ]);

        $file = $validated['statement'];
        $path = $file->store('statement-imports/'.$request->user()->id, 'local');

        $import = StatementImport::query()->create([
            'user_id' => $request->user()->id,
            'original_filename' => $file->getClientOriginalName(),
            'storage_path' => $path,
            'file_size' => $file->getSize() ?: 0,
            'status' => StatementImport::STATUS_FAILED,
        ]);

        try {
            $holdings = $extractor->extract(
                Storage::disk('local')->path($path),
                $file->getClientOriginalName(),
            );
        } catch (Throwable $exception) {
            $import->update([
                'status' => StatementImport::STATUS_FAILED,
                'error_message' => $exception->getMessage(),
            ]);

            return redirect()
                ->route('statements.create')
                ->withErrors([
                    'statement' => 'Helmio could not read holdings from that PDF. Check that it is a text statement, then try again or connect the brokerage.',
                ]);
        }

        $import->update([
            'status' => StatementImport::STATUS_EXTRACTED,
            'error_message' => null,
            'extracted_holdings' => $holdings,
        ]);

        return redirect()->route('statements.show', $import);
    }

    public function show(Request $request, StatementImport $statementImport): View|RedirectResponse
    {
        if ($redirect = $this->ensureStatementAccess($request)) {
            return $redirect;
        }

        $this->authorizeImport($request, $statementImport);

        abort_unless(
            $statementImport->status === StatementImport::STATUS_EXTRACTED,
            404,
        );

        return view('statements.show', [
            'import' => $statementImport,
            'holdings' => $statementImport->extracted_holdings ?? [],
        ]);
    }

    public function confirm(
        Request $request,
        StatementImport $statementImport,
        PortfolioAnalyticsDispatcher $dispatcher,
    ): RedirectResponse {
        if ($redirect = $this->ensureStatementAccess($request)) {
            return $redirect;
        }

        $this->authorizeImport($request, $statementImport);

        abort_unless(
            $statementImport->status === StatementImport::STATUS_EXTRACTED,
            404,
        );

        $validated = $request->validate([
            'holdings' => ['required', 'array', 'min:1'],
            'holdings.*.include' => ['nullable', 'boolean'],
            'holdings.*.symbol' => ['nullable', 'string', 'max:12'],
            'holdings.*.name' => ['required', 'string', 'max:150'],
            'holdings.*.quantity' => ['required', 'numeric', 'min:0'],
            'holdings.*.value' => ['required', 'numeric', 'min:0'],
            'holdings.*.account_type' => ['required', 'in:individual,traditional_ira,roth_ira,401k,annuity'],
        ]);

        $rows = collect($validated['holdings'])
            ->filter(fn (array $row): bool => filter_var($row['include'] ?? false, FILTER_VALIDATE_BOOLEAN))
            ->map(function (array $row): array {
                $symbol = strtoupper(trim((string) ($row['symbol'] ?? '')));

                return [
                    'symbol' => $symbol !== '' ? $symbol : null,
                    'name' => trim($row['name']),
                    'quantity' => (float) $row['quantity'],
                    'value' => (float) $row['value'],
                    'account_type' => $row['account_type'],
                ];
            })
            ->filter(fn (array $row): bool => $row['name'] !== '' && ($row['value'] > 0 || $row['quantity'] > 0))
            ->values();

        if ($rows->isEmpty()) {
            return back()->withErrors([
                'holdings' => 'Keep at least one holding with a value before running the review.',
            ]);
        }

        DB::transaction(function () use ($request, $statementImport, $rows): void {
            $asOf = now()->toDateString();

            foreach ($rows->groupBy('account_type') as $accountType => $group) {
                $account = InvestmentAccount::query()->create([
                    'user_id' => $request->user()->id,
                    'name' => $this->accountName($statementImport->original_filename, (string) $accountType),
                    'account_type' => $accountType,
                    'currency' => 'USD',
                    'current_value' => round($group->sum('value'), 2),
                    'cash_value' => 0,
                    'status' => 'active',
                    'metadata' => [
                        'source' => 'statement_import',
                        'statement_import_id' => $statementImport->id,
                    ],
                ]);

                foreach ($group as $row) {
                    $securityType = $accountType === 'annuity'
                        || str_contains(strtolower($row['name']), 'annuity')
                        ? 'annuity'
                        : ($row['symbol'] !== null ? 'stock' : 'other');

                    $security = Security::query()->firstOrCreate(
                        [
                            'symbol' => $row['symbol'],
                            'security_type' => $securityType,
                            ...($row['symbol'] === null ? ['name' => $row['name']] : []),
                        ],
                        [
                            'name' => $row['name'],
                            'asset_class' => $securityType === 'annuity' ? 'Annuity' : null,
                        ],
                    );

                    $quantity = $row['quantity'] > 0 ? $row['quantity'] : 1;
                    Holding::query()->create([
                        'investment_account_id' => $account->id,
                        'security_id' => $security->id,
                        'quantity' => $quantity,
                        'price' => $quantity > 0 ? $row['value'] / $quantity : $row['value'],
                        'market_value' => $row['value'],
                        'as_of_date' => $asOf,
                        'metadata' => [
                            'source' => 'statement_import',
                            'statement_import_id' => $statementImport->id,
                        ],
                    ]);
                }
            }

            $statementImport->update([
                'status' => StatementImport::STATUS_CONFIRMED,
                'confirmed_holdings' => $rows->all(),
                'confirmed_at' => now(),
                'error_message' => null,
            ]);
        });

        $dispatcher->dispatch(
            $request->user(),
            'statement_import',
        );

        return redirect()
            ->route('dashboard')
            ->with('status', 'The statement holdings were saved. Helmio is running the same review it uses for connected accounts.');
    }

    /**
     * A statement can stand in for a brokerage connection during setup.
     * After onboarding, it stays part of the paid product.
     */
    private function ensureStatementAccess(Request $request): ?RedirectResponse
    {
        $user = $request->user();

        if ($user->onboarding_completed_at === null) {
            return null;
        }

        if (app(SubscriptionAccessService::class)->hasPremiumAccess($user)) {
            return null;
        }

        return redirect()
            ->route('billing.pricing')
            ->with('onboarding_notice', 'Choose a plan to upload a statement. Your free trial starts at checkout, and nothing is charged until it ends.');
    }

    private function authorizeImport(Request $request, StatementImport $import): void
    {
        abort_unless($import->user_id === $request->user()->id, 403);
    }

    private function accountName(string $filename, string $accountType): string
    {
        $base = Str::of($filename)->beforeLast('.')->replace(['_', '-'], ' ')->trim()->limit(80, '');
        $label = str($accountType)->replace('_', ' ')->title();

        return trim($base.' '.$label) !== ''
            ? trim($base.' '.$label)
            : 'Statement '.$label;
    }
}
