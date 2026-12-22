<?php

namespace App\Support;

use App\Models\ApiPlan;
use App\Models\ApiPurchase;
use App\Models\ApiSubscription;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Applies verified Razorpay subscription state without duplicate credit grants. */
class ApiSubscriptionManager
{
    public function __construct(private ApiCreditLedger $ledger) {}

    /**
     * @param  array<string, mixed>  $provider
     * @param  string  $eventType  checkout, subscription.activated, subscription.charged, etc.
     */
    public function sync(ApiSubscription $subscription, array $provider, string $eventType, ?string $paymentId = null, ?Carbon $eventAt = null): ApiSubscription
    {
        return DB::transaction(function () use ($subscription, $provider, $eventType, $paymentId, $eventAt) {
            $locked = ApiSubscription::where('id', $subscription->id)->lockForUpdate()->first();
            if (! $locked) {
                throw new InvalidArgumentException('API subscription not found');
            }
            if ($eventAt && $locked->last_provider_event_at && $eventAt->lt($locked->last_provider_event_at)) {
                return $locked;
            }

            $start = $this->date($provider['current_start'] ?? $provider['start_at'] ?? null)
                ?? $locked->current_period_start ?? now();
            $defaultEnd = (clone $start)->addDays($this->validityDays($locked));
            $end = $this->date($provider['current_end'] ?? $provider['end_at'] ?? null)
                ?? $locked->current_period_end ?? $defaultEnd;
            if ($end->lte($start)) {
                throw new InvalidArgumentException('Subscription period is invalid');
            }

            $providerStatus = (string) ($provider['status'] ?? $locked->provider_status ?? 'active');
            $grantEvent = in_array($eventType, ['checkout', 'subscription.activated', 'subscription.charged'], true);
            $isActive = $grantEvent && in_array($providerStatus, ['active', 'authenticated', 'activated', 'charged'], true)
                && $end->gt(now()) && ($eventType !== 'checkout' || $providerStatus !== 'authenticated');

            $locked->provider_status = $providerStatus;
            $locked->current_period_start = $start;
            $locked->current_period_end = $end;
            if ($eventAt) {
                $locked->last_provider_event_at = $eventAt;
            }
            if ($paymentId) {
                $locked->last_payment_id = $paymentId;
            }

            if (in_array($eventType, ['subscription.cancelled', 'subscription.completed', 'subscription.halted', 'subscription.expired'], true)) {
                $locked->cancel_at_period_end = $eventType === 'subscription.cancelled' && $end->gt(now());
                $locked->status = $locked->cancel_at_period_end ? 'active' : 'expired';
            } elseif ($isActive) {
                $locked->status = 'active';
                $locked->cancel_at_period_end = false;
            } elseif ($locked->status !== 'active' || $end->lte(now())) {
                $locked->status = $end->lte(now()) ? 'expired' : 'pending';
            }

            $purchase = ApiPurchase::where('id', $locked->api_purchase_id)->lockForUpdate()->first();
            if ($purchase && $purchase->status !== 'paid' && $isActive) {
                $purchase->update([
                    'status' => 'paid',
                    'razorpay_payment_id' => $paymentId ?? $purchase->razorpay_payment_id,
                    'razorpay_subscription_id' => $locked->razorpay_subscription_id,
                    'starts_at' => $start,
                    'expires_at' => $end,
                ]);
            }

            // A charged/activated event for an already-recorded period is a retry,
            // not another purchase. Only a genuinely new period adds credits.
            if ($isActive && $end->gt(now()) && (! $locked->credits_through || $end->gt($locked->credits_through))) {
                $this->ledger->add(
                    $locked->workspace_id,
                    (int) $locked->credits_per_month,
                    $locked->api_purchase_id,
                    'Monthly API subscription period',
                );
                $locked->credits_through = $end;
            }
            $locked->save();

            return $locked;
        });
    }

    public function expireIfNeeded(ApiSubscription $subscription): ApiSubscription
    {
        if ($subscription->current_period_end && $subscription->current_period_end->lte(now())
            && in_array($subscription->status, ['active', 'pending'], true)) {
            $subscription->update(['status' => 'expired']);
        }

        return $subscription->fresh();
    }

    private function validityDays(ApiSubscription $subscription): int
    {
        return (int) (ApiPlan::where('id', $subscription->api_plan_id)->value('validity_days') ?? 30);
    }

    private function date(mixed $value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_numeric($value)) {
            return Carbon::createFromTimestamp((int) $value);
        }

        return Carbon::parse($value);
    }
}
