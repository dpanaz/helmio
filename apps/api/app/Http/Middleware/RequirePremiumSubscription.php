<?php

namespace App\Http\Middleware;

use App\Http\Controllers\OnboardingController;
use App\Services\Billing\SubscriptionAccessService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequirePremiumSubscription
{
    public function __construct(
        private readonly SubscriptionAccessService $accessService,
    ) {}

    public function handle(
        Request $request,
        Closure $next,
    ): Response {
        $user = $request->user();

        if (
            $user === null
            || ! $this->accessService
                ->hasPremiumAccess($user)
        ) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Complete checkout to unlock your Helmio results.',
                    'code' => 'subscription_required',
                ], 402);
            }

            if ($user === null) {
                return redirect()->route('login');
            }

            $onboarding = app(OnboardingController::class);
            $setup = $onboarding->redirectToNextStep($user);
            $trialDays = (int) config('services.stripe.trial_days', 14);
            $notice = $setup->getTargetUrl() === route('billing.pricing')
                ? "Choose a plan to unlock your results. Your first {$trialDays} days are free, and nothing is charged until the trial ends."
                : 'Finish linking an account to see your dashboard. You can review plans here. Nothing is charged until the free trial ends.';

            return redirect()
                ->route('billing.pricing')
                ->with('onboarding_notice', $notice);
        }

        return $next($request);
    }
}
