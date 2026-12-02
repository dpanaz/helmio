<?php

namespace App\Http\Controllers;

use App\Jobs\BuildPortfolioAnalytics;
use App\Jobs\GenerateAiPortfolioInsight;
use App\Models\BrokerageConnection;
use App\Models\InvestorProfile;
use App\Models\PortfolioAnalysisRun;
use App\Models\User;
use App\Services\Billing\SubscriptionAccessService;
use App\Services\Brokerage\BrokerageProviderManager;
use App\Services\Dashboard\DashboardService;
use App\Services\Onboarding\AccountProfileSetupService;
use App\Services\Onboarding\ReviewPreparationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class OnboardingController extends Controller
{
    public function __construct(
        private readonly SubscriptionAccessService $subscriptionAccess,
        private readonly ReviewPreparationService $preparation,
    ) {}

    public function index(Request $request): RedirectResponse
    {
        return $this->redirectToNextStep($request->user());
    }

    public function welcome(Request $request): RedirectResponse
    {
        return $this->redirectToNextStep($request->user());
    }

    public function profile(Request $request): View|RedirectResponse
    {
        if ($redirect = $this->accessRedirect($request->user())) {
            return $redirect;
        }

        return view('onboarding.profile', ['investorProfile' => $request->user()->investorProfile]);
    }

    public function saveProfile(Request $request): RedirectResponse
    {
        if ($redirect = $this->accessRedirect($request->user())) {
            return $redirect;
        }

        $validated = $request->validate([
            'primary_objective' => ['required', Rule::in(array_keys(InvestorProfile::objectiveOptions()))],
            'investment_experience' => ['required', Rule::in(['beginner', 'intermediate', 'advanced'])],
            'risk_tolerance' => ['required', Rule::in(array_keys(InvestorProfile::riskToleranceOptions()))],
        ]);
        InvestorProfile::updateOrCreate(['user_id' => $request->user()->id], $validated);
        $request->user()->unsetRelation('investorProfile');

        return redirect()->route('onboarding.connect');
    }

    public function connect(Request $request, BrokerageProviderManager $manager): View|RedirectResponse
    {
        if ($redirect = $this->prerequisiteRedirect($request->user(), false)) {
            return $redirect;
        }
        if ($this->hasConnectedAccount($request->user())) {
            return redirect()->route('onboarding.syncing');
        }

        $providers = collect($manager->availableProviders());
        if (app()->environment('production')) {
            $providers = $providers->reject(fn (string $provider): bool => $provider === 'fake');
        }

        $user = $request->user();

        return view('onboarding.connect', [
            'providers' => $providers->values(),
            'trialDays' => (int) config('services.stripe.trial_days', 14),
            'needsRetry' => $user->brokerageConnections()
                ->whereIn('status', [
                    BrokerageConnection::STATUS_PENDING,
                    BrokerageConnection::STATUS_ERROR,
                    'failed',
                ])->exists(),
        ]);
    }

    public function syncing(Request $request): View|RedirectResponse
    {
        if ($redirect = $this->prerequisiteRedirect($request->user())) {
            return $redirect;
        }
        $state = $this->preparation->status($request->user());
        if ($state['ready']) {
            return redirect()->route('onboarding.complete');
        }

        return view('onboarding.syncing', ['preparation' => $state]);
    }

    public function status(Request $request): JsonResponse|RedirectResponse
    {
        if ($redirect = $this->prerequisiteRedirect($request->user())) {
            return $redirect;
        }

        return response()->json($this->preparation->status($request->user()));
    }

    public function retry(Request $request): RedirectResponse
    {
        if ($redirect = $this->prerequisiteRedirect($request->user())) {
            return $redirect;
        }
        $run = PortfolioAnalysisRun::query()->where('user_id', $request->user()->id)->latest('id')->first();
        if ($run?->status === PortfolioAnalysisRun::STATUS_FAILED) {
            $claimed = PortfolioAnalysisRun::query()->whereKey($run->id)
                ->where('status', PortfolioAnalysisRun::STATUS_FAILED)
                ->update(['status' => PortfolioAnalysisRun::STATUS_PENDING, 'current_step' => 'starting', 'failed_at' => null]);
            if ($claimed) {
                BuildPortfolioAnalytics::dispatch($run->id);
            }
        } elseif ($run?->status === PortfolioAnalysisRun::STATUS_READY) {
            GenerateAiPortfolioInsight::dispatch($request->user()->id, 'manual_regenerate');
        } else {
            return redirect()->route('brokerage-connections.index');
        }

        return redirect()->route('onboarding.syncing')->with('success', 'Your review is being prepared again.');
    }

    /** All former reveal URLs land on the same first review. */
    public function complete(Request $request, DashboardService $dashboard): View|RedirectResponse
    {
        if ($redirect = $this->prerequisiteRedirect($request->user())) {
            return $redirect;
        }
        if (! $this->preparation->status($request->user())['ready']) {
            return redirect()->route('onboarding.syncing');
        }

        return view('onboarding.complete', ['dashboard' => $dashboard->build($request->user()->id)]);
    }

    public function finish(Request $request): RedirectResponse
    {
        if ($redirect = $this->prerequisiteRedirect($request->user())) {
            return $redirect;
        }
        if (! $this->preparation->status($request->user())['ready']) {
            return redirect()->route('onboarding.syncing');
        }
        $request->user()->forceFill(['onboarding_completed_at' => now()])->save();

        return redirect()->route('dashboard');
    }

    public function redirectToNextStep(User $user): RedirectResponse
    {
        if ($redirect = $this->prerequisiteRedirect($user)) {
            return $redirect;
        }

        return redirect()->route($user->onboarding_completed_at ? 'dashboard' : 'onboarding.syncing');
    }

    /** Send the customer back to setup and say why the page they asked for is closed. */
    public function blockedRedirect(User $user): RedirectResponse
    {
        $redirect = $this->redirectToNextStep($user);
        $redirect->with('onboarding_notice', $this->noticeForRedirect($redirect));

        if ($status = session('status')) {
            $redirect->with('status', $status);
        }

        return $redirect;
    }

    public function noticeForRedirect(RedirectResponse $redirect): string
    {
        $trialDays = (int) config('services.stripe.trial_days', 14);
        $target = $redirect->getTargetUrl();

        return match ($target) {
            route('onboarding.profile') => 'Tell us a little about you before the rest of Helmio opens.',
            route('onboarding.connect'), route('onboarding.accounts') => 'Finish linking an account to see your dashboard.',
            route('billing.pricing') => "Choose a plan when you are ready. Your first {$trialDays} days are free, and nothing is charged until the trial ends.",
            route('onboarding.syncing') => 'Your first review is still being prepared.',
            default => 'Finish setup to continue.',
        };
    }

    public function setupStepFor(User $user): int
    {
        $target = $this->redirectToNextStep($user)->getTargetUrl();

        return match ($target) {
            route('onboarding.profile') => 1,
            route('onboarding.connect'), route('onboarding.accounts') => 2,
            default => 3,
        };
    }

    public function isComplete(User $user): bool
    {
        return $this->isDemoUser($user) || (
            $this->subscriptionAccess->hasPremiumAccess($user)
            && $this->hasCompletedInvestorProfile($user)
            && $this->hasConnectedAccount($user)
            && $user->onboarding_completed_at !== null
        );
    }

    private function accessRedirect(User $user): ?RedirectResponse
    {
        if ($this->isDemoUser($user)) {
            return redirect()->route('dashboard');
        }

        return null;
    }

    public function prerequisiteRedirect(User $user, bool $requireConnection = true): ?RedirectResponse
    {
        if ($redirect = $this->accessRedirect($user)) {
            return $redirect;
        }
        if (! $this->hasCompletedInvestorProfile($user)) {
            return redirect()->route('onboarding.profile');
        }
        if ($requireConnection && ! $this->hasConnectedAccount($user)) {
            return redirect()->route('onboarding.connect');
        }
        if ($requireConnection && $user->onboarding_completed_at === null
            && (! $user->investmentAccounts()->exists()
                || app(AccountProfileSetupService::class)->nextAccount($user) !== null)) {
            return redirect()->route('onboarding.accounts');
        }
        if ($requireConnection && ! $this->subscriptionAccess->hasPremiumAccess($user)) {
            return redirect()->route('billing.pricing');
        }

        return null;
    }

    private function hasCompletedInvestorProfile(User $user): bool
    {
        $profile = $user->investorProfile;

        // Account timeframes and withdrawal needs are collected after linking.
        return $profile !== null && ($user->onboarding_completed_at !== null || (
            filled($profile->primary_objective)
            && filled($profile->investment_experience)
            && filled($profile->risk_tolerance)
        ));
    }

    public function hasSyncingConnection(User $user): bool
    {
        return $user->brokerageConnections()
            ->whereIn('status', [
                BrokerageConnection::STATUS_ACTIVE,
                BrokerageConnection::STATUS_SYNCING,
                BrokerageConnection::STATUS_REAUTHORIZATION_REQUIRED,
            ])->exists();
    }

    private function hasConnectedAccount(User $user): bool
    {
        // A portal visit that never finishes stays pending or errors. That is
        // not a linked account, and it must not trap the customer on the
        // waiting screen.
        return $user->investmentAccounts()->exists() || $this->hasSyncingConnection($user);
    }

    private function isDemoUser(User $user): bool
    {
        return strtolower((string) $user->email) === 'demo@myhelmio.com';
    }
}
