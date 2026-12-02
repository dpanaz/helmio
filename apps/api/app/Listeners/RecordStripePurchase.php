<?php

namespace App\Listeners;

use App\Models\User;
use App\Services\Analytics\ProductAnalytics;
use App\Services\Marketing\MarketingConversionService;
use Laravel\Cashier\Events\WebhookHandled;

class RecordStripePurchase
{
    public function __construct(
        private readonly MarketingConversionService $conversions,
        private readonly ProductAnalytics $analytics,
    ) {}

    public function handle(
        WebhookHandled $event,
    ): void {
        $payload = $event->payload;
        $type = data_get($payload, 'type');

        if ($type === 'customer.subscription.deleted') {
            $this->recordTrialCanceled($payload);

            return;
        }

        if ($type !== 'invoice.payment_succeeded') {
            return;
        }

        $invoice = data_get(
            $payload,
            'data.object',
            [],
        );

        $invoiceId = data_get(
            $invoice,
            'id',
        );

        $stripeCustomerId = data_get(
            $invoice,
            'customer',
        );

        $amountPaidInCents = (int) data_get(
            $invoice,
            'amount_paid',
            0,
        );

        if (
            ! is_string($invoiceId)
            || $invoiceId === ''
            || ! is_string($stripeCustomerId)
            || $stripeCustomerId === ''
        ) {
            return;
        }

        $user = User::query()
            ->where(
                'stripe_id',
                $stripeCustomerId,
            )
            ->first();

        if (! $user) {
            return;
        }

        $billingReason = data_get($invoice, 'billing_reason');

        /*
         * Stripe may generate a $0 invoice when a trial
         * begins. That is not a paid conversion.
         */
        if ($amountPaidInCents <= 0) {
            if ($billingReason === 'subscription_create') {
                $this->analytics->capture('trial_started', [
                    'plan' => (string) data_get($user->signup_attribution, 'plan', ''),
                ], $user);
            }

            return;
        }

        $this->conversions->record(
            type: 'PURCHASE',
            user: $user,
            value: $amountPaidInCents / 100,
            metadata: [
                'stripe_invoice_id' => $invoiceId,

                'stripe_event_id' => data_get($payload, 'id'),

                'billing_reason' => data_get(
                    $invoice,
                    'billing_reason',
                ),

                'currency' => strtoupper(
                    (string) data_get(
                        $invoice,
                        'currency',
                        'usd',
                    ),
                ),
            ],
            conversionId: 'stripe_invoice_'.$invoiceId,
        );

        $trialEnds = $user->subscription('default')?->trial_ends_at;

        if (
            $billingReason === 'subscription_cycle'
            && $trialEnds
            && $trialEnds->greaterThan(now()->subDays(3))
            && $trialEnds->lessThanOrEqualTo(now()->addDay())
        ) {
            $this->analytics->capture('trial_converted', [
                'plan' => (string) data_get($user->signup_attribution, 'plan', ''),
            ], $user);
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function recordTrialCanceled(array $payload): void
    {
        $subscription = data_get($payload, 'data.object', []);
        $trialEnd = data_get($subscription, 'trial_end');
        $canceledAt = data_get($subscription, 'canceled_at') ?? time();

        if (! is_numeric($trialEnd) || (int) $trialEnd < (int) $canceledAt) {
            return;
        }

        $stripeCustomerId = data_get($subscription, 'customer');

        if (! is_string($stripeCustomerId) || $stripeCustomerId === '') {
            return;
        }

        $user = User::query()
            ->where('stripe_id', $stripeCustomerId)
            ->first();

        if (! $user) {
            return;
        }

        $this->analytics->capture('trial_canceled', [
            'plan' => (string) data_get($user->signup_attribution, 'plan', ''),
        ], $user);
    }
}
