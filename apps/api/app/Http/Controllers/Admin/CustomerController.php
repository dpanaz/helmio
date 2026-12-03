<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\MarketData\MissingHistoricalPriceReport;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CustomerController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->string('search'));

        $customers = User::query()
            ->whereDoesntHave('staffRoles')
            ->when(
                $search !== '',
                fn ($query) => $query->where(
                    fn ($query) => $query
                        ->where('name', 'like', '%'.$search.'%')
                        ->orWhere('email', 'like', '%'.$search.'%'),
                ),
            )
            ->withCount([
                'investmentAccounts',
                'brokerageConnections as active_brokerage_connections_count' =>
                    fn ($query) => $query->where('status', 'active'),
                'askHelmioConversations',
            ])
            ->latest()
            ->paginate(25)
            ->withQueryString();

        return view('admin.customers.index', compact('customers', 'search'));
    }

    public function show(User $customer, MissingHistoricalPriceReport $missingPrices): View
    {
        abort_if($customer->isStaff(), 404);

        $customer->load([
            'investmentAccounts.institution',
            'investmentAccounts.brokerageConnection',
            'brokerageConnections',
            'investorProfile',
            'subscriptions',
        ])->loadCount([
            'brokerageConnections as active_brokerage_connections_count' =>
                fn ($query) => $query->where('status', 'active'),
            'askHelmioConversations',
            'askHelmioMessages',
        ]);

        return view('admin.customers.show', [
            'customer' => $customer,
            'missingPrices' => $missingPrices->forUser($customer),
        ]);
    }
}
