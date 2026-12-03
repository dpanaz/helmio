<?php

namespace App\Http\Controllers;

use App\Models\AuditFinding;
use App\Models\HelmScoreSnapshot;
use App\Services\MarketData\MissingHistoricalPriceReport;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardCategoryController extends Controller
{
    /**
     * @var array<string, array{label: string, summary: string, route: string}>
     */
    private const CATEGORIES = [
        'cost' => [
            'label' => 'Cost',
            'summary' => 'What you pay each year to hold this portfolio, including advice, account fees, and fund expenses.',
            'route' => 'analytics.costs',
        ],
        'diversification' => [
            'label' => 'Diversification',
            'summary' => 'How concentrated the portfolio is across holdings, asset classes, and sectors Helmio can see.',
            'route' => 'analytics.diversification',
        ],
        'performance' => [
            'label' => 'Performance',
            'summary' => 'How the portfolio has done over the period Helmio can measure, compared with a benchmark when one is available.',
            'route' => 'analytics.performance',
        ],
        'risk' => [
            'label' => 'Risk Management',
            'summary' => 'How much the portfolio has moved around, and whether that lines up with the risk you said you can accept.',
            'route' => 'analytics.risk',
        ],
        'trading' => [
            'label' => 'Trading',
            'summary' => 'How often positions are bought and sold, including activity that can add cost without a clear benefit.',
            'route' => 'analytics.trading-discipline',
        ],
        'cash' => [
            'label' => 'Cash',
            'summary' => 'How much of the portfolio is sitting in cash, and whether that drag is large enough to matter.',
            'route' => 'analytics.cash-drag',
        ],
        'tax' => [
            'label' => 'Tax',
            'summary' => 'Tax-related activity Helmio can see, such as gains, losses, and wash-sale patterns.',
            'route' => 'analytics.tax-efficiency',
        ],
    ];

    public function show(Request $request, string $category, MissingHistoricalPriceReport $missingPrices): View
    {
        abort_unless(isset(self::CATEGORIES[$category]), 404);

        $definition = self::CATEGORIES[$category];
        $user = $request->user();

        $snapshot = HelmScoreSnapshot::query()
            ->where('user_id', $user->id)
            ->latest('id')
            ->first();

        $details = $snapshot?->score_details;
        if (is_string($details)) {
            $decoded = json_decode($details, true);
            $details = is_array($decoded) ? $decoded : [];
        }
        $details = is_array($details) ? $details : [];

        $categoryData = data_get($details, 'categories.'.$category, []);
        if (! is_array($categoryData)) {
            $categoryData = [];
        }

        $findings = AuditFinding::query()
            ->where('user_id', $user->id)
            ->where('status', AuditFinding::STATUS_OPEN)
            ->where('category', $category)
            ->orderByDesc('last_detected_at')
            ->limit(5)
            ->get();

        $showMissingPrices = $category === 'performance'
            && (int) $request->session()->get('customer_preview.customer_user_id') === $user->id;

        return view('dashboard.category', [
            'categoryKey' => $category,
            'definition' => $definition,
            'category' => $categoryData,
            'calculatedFor' => $snapshot?->calculated_for_date,
            'findings' => $findings,
            'missingPrices' => $showMissingPrices ? $missingPrices->forUser($user) : null,
        ]);
    }
}
