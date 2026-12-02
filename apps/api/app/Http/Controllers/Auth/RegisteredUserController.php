<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\MarketingVisit;
use App\Models\User;
use App\Services\Analytics\ProductAnalytics;
use App\Services\Billing\BillingPlanService;
use App\Services\Support\WelcomeConversationService;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class RegisteredUserController extends Controller
{
    /**
     * Display the registration view.
     */
    public function create(Request $request, BillingPlanService $plans): View
    {
        $plan = $this->rememberPlan($request);
        $amount = null;

        if ($plan) {
            try {
                $amount = $plans->amount($plan);
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return view('auth.register', [
            'selectedPlan' => $plan,
            'selectedPlanAmount' => $amount,
            'trialDays' => (int) config('services.stripe.trial_days', 14),
        ]);
    }

    /**
     * Handle an incoming registration request.
     *
     * @throws ValidationException
     */
    public function store(
        Request $request,
        WelcomeConversationService $welcome,
        ProductAnalytics $analytics,
    ): RedirectResponse {
        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
            'plan' => ['nullable', 'in:monthly,annual'],
        ]);

        $plan = $this->rememberPlan($request);
        $visit = $this->visit($request);
        $attribution = array_filter([
            'plan' => $plan,
            'landing_page' => $visit?->landing_page,
            'referrer' => $visit?->referrer,
            'utm_source' => $visit?->source,
            'utm_medium' => $visit?->medium,
            'utm_campaign' => $visit?->campaign,
        ], fn ($value) => filled($value));

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($request->password),
            'signup_attribution' => $attribution === [] ? null : $attribution,
        ]);

        event(new Registered($user));

        $welcome->createFor($user);

        $analytics->capture('signup_complete', [
            'plan' => $plan ?? '',
            'utm_source' => $visit?->source ?? '',
            'utm_medium' => $visit?->medium ?? '',
            'utm_campaign' => $visit?->campaign ?? '',
            'landing_page' => $visit?->landing_page ?? '',
        ], $user);

        Auth::login($user);

        return redirect(route('dashboard', absolute: false));
    }

    private function rememberPlan(Request $request): ?string
    {
        $plan = $request->input('plan', $request->query('plan', $request->session()->get('selected_plan')));

        if (! in_array($plan, ['monthly', 'annual'], true)) {
            return null;
        }

        $request->session()->put('selected_plan', $plan);

        return $plan;
    }

    private function visit(Request $request): ?MarketingVisit
    {
        $visitId = $request->session()->get('marketing_visit_id');

        if (! $visitId) {
            return null;
        }

        return MarketingVisit::query()->find($visitId);
    }
}
