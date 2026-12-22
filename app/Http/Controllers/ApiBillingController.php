<?php

namespace App\Http\Controllers;

use App\Models\ApiCreditTransaction;
use App\Models\ApiPlan;
use App\Models\ApiPurchase;
use App\Models\ApiSubscription;
use App\Models\Workspace;
use App\Support\ApiCreditLedger;
use App\Support\ApiPricing;
use App\Support\ApiSubscriptionManager;
use App\Support\RazorpayApi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

class ApiBillingController extends Controller
{
    public function __construct(
        private ApiPricing $pricing,
        private ApiCreditLedger $ledger,
        private RazorpayApi $razorpay,
        private ApiSubscriptionManager $subscriptions,
    ) {}

    private function wid(Request $request): string
    {
        $wid = $this->requireWorkspace($request);
        if (Workspace::where('id', $wid)->value('plan_status') === 'suspended') {
            abort(403, 'Your account is suspended');
        }

        return $wid;
    }

    public function index(Request $request): JsonResponse
    {
        $wid = $this->wid($request);

        return response()->json([
            'brand_name' => Workspace::where('id', $wid)->value('brand_name'),
            'plans' => $this->pricing->publicPlans(),
            'purchases' => $this->ownPurchases($wid),
            'subscriptions' => $this->ownSubscriptions($wid),
            'api_credit_balance' => $this->ledger->balance($wid),
            'api_credit_transactions' => ApiCreditTransaction::where('workspace_id', $wid)->latest('created_at')->limit(20)->get(),
            'admin_review' => (bool) $request->attributes->get('admin_uid'),
            'demo_mode' => self::demoMode(),
            'razorpay_key_id' => config('services.razorpay.key_id') ?: 'rzp_test_demo',
        ]);
    }

    public function checkout(Request $request): JsonResponse
    {
        if ($request->attributes->get('admin_uid')) {
            return response()->json(['error' => 'Admin review cannot create API purchases. Use the brand account for checkout.'], 403);
        }

        $data = $request->validate(['plan_id' => 'required|string']);
        $plan = ApiPlan::where('id', $data['plan_id'])->where('active', true)->first();
        if (! $plan) {
            return response()->json(['error' => 'API plan not found'], 404);
        }
        if ($plan->is_estimate) {
            return response()->json(['error' => 'This monthly plan is still an estimate. Please contact TrueMargin for confirmed pricing.'], 409);
        }
        if (! $this->pricing->settings()['enabled']) {
            return response()->json(['error' => 'API purchases are temporarily unavailable'], 503);
        }

        $wid = $this->wid($request);
        if ($plan->kind === 'monthly' && ApiSubscription::where('workspace_id', $wid)->where('status', 'active')->exists()) {
            return response()->json(['error' => 'You already have an active monthly API subscription'], 409);
        }

        $purchase = ApiPurchase::create([
            'id' => (string) Str::uuid(),
            'workspace_id' => $wid,
            ...$this->pricing->purchaseSnapshot($plan),
            'status' => 'pending',
            'fulfillment_status' => 'pending',
        ]);

        if (self::demoMode()) {
            $orderId = 'order_api_demo_'.Str::random(12);
            $subscriptionId = $plan->kind === 'monthly' ? 'sub_api_demo_'.Str::random(12) : null;
            $purchase->update([
                'razorpay_order_id' => $orderId,
                'razorpay_subscription_id' => $subscriptionId,
            ]);

            return response()->json([
                'ok' => true,
                'demo_mode' => true,
                'recurring' => $plan->kind === 'monthly',
                'purchase_id' => $purchase->id,
                'order_id' => $orderId,
                'subscription_id' => $subscriptionId,
                'amount_paise' => $purchase->price_paise,
                'plan' => $this->pricing->publicPlanArray($plan),
                'message' => 'Demo checkout: no real payment was taken. Confirm only to simulate a successful API purchase.',
            ]);
        }

        try {
            if ($plan->kind === 'monthly') {
                return $this->recurringCheckout($purchase, $plan, $wid);
            }

            $order = $this->razorpay->createOrder(
                (int) $purchase->price_paise,
                'tm_api_'.substr($purchase->id, 0, 8),
                ['plan' => $plan->id, 'workspace' => $wid, 'purchase' => $purchase->id],
            );
            if (empty($order['id'])) {
                throw new RuntimeException('Missing Razorpay order ID');
            }
            $purchase->update(['razorpay_order_id' => $order['id']]);

            return response()->json([
                'ok' => true,
                'demo_mode' => false,
                'recurring' => false,
                'purchase_id' => $purchase->id,
                'order_id' => $order['id'],
                'amount_paise' => $purchase->price_paise,
                'plan' => $this->pricing->publicPlanArray($plan),
                'key_id' => config('services.razorpay.key_id'),
            ]);
        } catch (RuntimeException $e) {
            $purchase->update(['status' => 'failed']);
            report($e);

            return response()->json(['error' => 'Payment checkout could not be created. Please try again.'], 502);
        }
    }

    private function recurringCheckout(ApiPurchase $purchase, ApiPlan $plan, string $wid): JsonResponse
    {
        $razorpayPlanId = $plan->razorpay_plan_id;
        if (! $razorpayPlanId || (int) $plan->razorpay_plan_price_paise !== (int) $purchase->price_paise) {
            $remotePlan = $this->razorpay->createPlan($plan, (int) $purchase->price_paise);
            if (empty($remotePlan['id'])) {
                throw new RuntimeException('Missing Razorpay plan ID');
            }
            $razorpayPlanId = $remotePlan['id'];
            $plan->update([
                'razorpay_plan_id' => $razorpayPlanId,
                'razorpay_plan_price_paise' => $purchase->price_paise,
            ]);
        }

        $remote = $this->razorpay->createSubscription($razorpayPlanId, $wid, $purchase->id);
        if (empty($remote['id'])) {
            throw new RuntimeException('Missing Razorpay subscription ID');
        }
        $purchase->update(['razorpay_subscription_id' => $remote['id']]);
        $this->newSubscription($purchase, $remote);

        return response()->json([
            'ok' => true,
            'demo_mode' => false,
            'recurring' => true,
            'purchase_id' => $purchase->id,
            'subscription_id' => $remote['id'],
            'amount_paise' => $purchase->price_paise,
            'plan' => $this->pricing->publicPlanArray($plan),
            'key_id' => config('services.razorpay.key_id'),
            'message' => 'Authorize the monthly mandate. Access starts after Razorpay confirms the subscription.',
        ]);
    }

    public function verify(Request $request): JsonResponse
    {
        if ($request->attributes->get('admin_uid')) {
            return response()->json(['error' => 'Admin review cannot verify API purchases. Use the brand account for checkout.'], 403);
        }

        $data = $request->validate([
            'purchase_id' => 'required|string',
            'razorpay_order_id' => 'nullable|string',
            'razorpay_payment_id' => 'nullable|string',
            'razorpay_signature' => 'nullable|string',
            'razorpay_subscription_id' => 'nullable|string',
            'demo_confirmation' => 'sometimes|boolean',
        ]);
        $wid = $this->wid($request);
        $purchase = ApiPurchase::where('id', $data['purchase_id'])->where('workspace_id', $wid)->first();
        if (! $purchase) {
            return response()->json(['error' => 'API purchase not found'], 404);
        }
        if ($purchase->status === 'paid') {
            return response()->json(['ok' => true, 'message' => 'This API purchase is already verified.', 'purchase' => $this->purchasePayload($purchase)]);
        }
        if ($purchase->status !== 'pending') {
            return response()->json(['error' => 'This API purchase cannot be verified'], 409);
        }

        if (self::demoMode()) {
            $orderId = (string) $purchase->razorpay_order_id;
            if (! str_starts_with($orderId, 'order_api_demo_') || $orderId !== ($data['razorpay_order_id'] ?? '') || ! $request->boolean('demo_confirmation')) {
                return response()->json(['error' => 'Demo confirmation does not match this purchase'], 400);
            }
            $paymentId = 'pay_demo_'.Str::random(12);
            $this->completeDemo($purchase, $paymentId);

            return response()->json([
                'ok' => true,
                'message' => $purchase->plan_kind === 'monthly'
                    ? 'Demo monthly subscription activated. No real recurring payment was taken.'
                    : 'API credits added to your separate TrueMargin API balance.',
                'purchase' => $this->purchasePayload($purchase->fresh()),
            ]);
        }

        $paymentId = (string) ($data['razorpay_payment_id'] ?? '');
        $signature = (string) ($data['razorpay_signature'] ?? '');
        if ($paymentId === '' || $signature === '') {
            return response()->json(['error' => 'Payment verification failed'], 400);
        }

        if ($purchase->plan_kind === 'monthly') {
            return $this->verifyRecurring($purchase, $data, $paymentId, $signature);
        }

        $orderId = (string) ($data['razorpay_order_id'] ?? '');
        if ($orderId === '' || $orderId !== $purchase->razorpay_order_id) {
            return response()->json(['error' => 'Payment does not belong to this API purchase'], 400);
        }
        $expected = hash_hmac('sha256', $orderId.'|'.$paymentId, (string) config('services.razorpay.key_secret'));
        if (! hash_equals($expected, $signature)) {
            return response()->json(['error' => 'Payment verification failed'], 400);
        }
        $this->completeOneTime($purchase, $paymentId);

        return response()->json([
            'ok' => true,
            'message' => 'API credits added to your separate TrueMargin API balance.',
            'purchase' => $this->purchasePayload($purchase->fresh()),
        ]);
    }

    private function verifyRecurring(ApiPurchase $purchase, array $data, string $paymentId, string $signature): JsonResponse
    {
        $subscriptionId = (string) ($data['razorpay_subscription_id'] ?? $purchase->razorpay_subscription_id);
        if ($subscriptionId === '' || $subscriptionId !== $purchase->razorpay_subscription_id) {
            return response()->json(['error' => 'Subscription does not belong to this API purchase'], 400);
        }
        // Razorpay subscription checkout signs payment_id|subscription_id.
        $expected = hash_hmac('sha256', $paymentId.'|'.$subscriptionId, (string) config('services.razorpay.key_secret'));
        if (! hash_equals($expected, $signature)) {
            return response()->json(['error' => 'Payment verification failed'], 400);
        }

        try {
            $remote = $this->razorpay->subscription($subscriptionId);
            if (($remote['id'] ?? '') !== $subscriptionId) {
                return response()->json(['error' => 'Subscription verification failed'], 400);
            }
            $local = ApiSubscription::where('api_purchase_id', $purchase->id)->first()
                ?? $this->newSubscription($purchase, $remote);
            $local = $this->subscriptions->sync($local, $remote, 'checkout', $paymentId);
            $purchase->refresh();
            if ($purchase->status === 'paid' && $local->status === 'active') {
                return response()->json([
                    'ok' => true,
                    'message' => 'Monthly API subscription activated. Future renewals are confirmed by Razorpay webhooks.',
                    'purchase' => $this->purchasePayload($purchase),
                ]);
            }

            return response()->json([
                'ok' => true,
                'pending_activation' => true,
                'message' => 'Mandate received. Access will start when Razorpay activates the subscription.',
                'purchase' => $this->purchasePayload($purchase),
            ], 202);
        } catch (RuntimeException $e) {
            report($e);

            return response()->json(['error' => 'Razorpay could not confirm the subscription. Please try again.'], 502);
        } catch (InvalidArgumentException $e) {
            return response()->json(['error' => 'Subscription period could not be verified'], 400);
        }
    }

    private function completeOneTime(ApiPurchase $purchase, string $paymentId): void
    {
        DB::transaction(function () use ($purchase, $paymentId) {
            $locked = ApiPurchase::where('id', $purchase->id)->lockForUpdate()->first();
            if ($locked->status === 'paid') {
                return;
            }
            $starts = now();
            $locked->update([
                'status' => 'paid',
                'razorpay_payment_id' => $paymentId,
                'starts_at' => $starts,
                'expires_at' => (clone $starts)->addDays((int) $locked->validity_days),
            ]);
            $this->ledger->add($locked->workspace_id, (int) $locked->credits, $locked->id, 'API credit pack');
        });
    }

    private function completeDemo(ApiPurchase $purchase, string $paymentId): void
    {
        DB::transaction(function () use ($purchase, $paymentId) {
            $locked = ApiPurchase::where('id', $purchase->id)->lockForUpdate()->first();
            if ($locked->status === 'paid') {
                return;
            }
            $starts = now();
            $expires = (clone $starts)->addDays((int) $locked->validity_days);
            $locked->update([
                'status' => 'paid', 'razorpay_payment_id' => $paymentId,
                'starts_at' => $starts, 'expires_at' => $expires,
            ]);
            if ($locked->plan_kind === 'monthly') {
                $subscription = ApiSubscription::where('api_purchase_id', $locked->id)->first();
                if (! $subscription) {
                    $subscription = $this->newSubscription($locked, [
                        'id' => $locked->razorpay_subscription_id,
                        'status' => 'active',
                        'total_count' => 120,
                    ]);
                }
                $subscription->update([
                    'status' => 'active', 'provider_status' => 'active',
                    'current_period_start' => $starts, 'current_period_end' => $expires,
                    'credits_through' => $expires, 'last_provider_event_at' => now(),
                    'last_payment_id' => $paymentId,
                ]);
            }
            $this->ledger->add($locked->workspace_id, (int) $locked->credits, $locked->id, 'Monthly API subscription period');
        });
    }

    private function newSubscription(ApiPurchase $purchase, array $remote): ApiSubscription
    {
        return ApiSubscription::create([
            'id' => (string) Str::uuid(),
            'workspace_id' => $purchase->workspace_id,
            'api_plan_id' => $purchase->api_plan_id,
            'api_purchase_id' => $purchase->id,
            'status' => 'pending',
            'credits_per_month' => $purchase->credits,
            'price_paise' => $purchase->price_paise,
            'razorpay_subscription_id' => $remote['id'] ?? $purchase->razorpay_subscription_id,
            'razorpay_plan_id' => $remote['plan_id'] ?? null,
            'provider_status' => $remote['status'] ?? 'created',
            'total_count' => (int) ($remote['total_count'] ?? 120),
        ]);
    }

    private function ownPurchases(string $wid): array
    {
        return ApiPurchase::where('workspace_id', $wid)->latest('created_at')->limit(20)->get()
            ->map(fn (ApiPurchase $p) => $this->purchasePayload($p))->values()->all();
    }

    /** Customer-safe purchase fields; provider cost and markup stay admin-only. */
    private function purchasePayload(ApiPurchase $p): array
    {
        return [
            'id' => $p->id,
            'plan_kind' => $p->plan_kind,
            'plan_name' => $p->plan_name,
            'credits' => $p->credits,
            'validity_days' => $p->validity_days,
            'price_paise' => $p->price_paise,
            'gst_percent' => $p->gst_percent,
            'prices_include_gst' => $p->prices_include_gst,
            'status' => $p->status,
            'fulfillment_status' => $p->fulfillment_status,
            'starts_at' => $p->starts_at,
            'expires_at' => $p->expires_at,
            'created_at' => $p->created_at,
        ];
    }

    private function ownSubscriptions(string $wid): array
    {
        return ApiSubscription::with(['purchase', 'plan'])->where('workspace_id', $wid)->latest('created_at')->get()->map(fn (ApiSubscription $s) => [
            'id' => $s->id,
            'api_plan_id' => $s->api_plan_id,
            'plan_name' => $s->purchase?->plan_name ?? $s->plan?->name ?? $s->api_plan_id,
            'status' => $s->status,
            'provider_status' => $s->provider_status,
            'credits_per_month' => $s->credits_per_month,
            'price_paise' => $s->price_paise,
            'current_period_start' => $s->current_period_start,
            'current_period_end' => $s->current_period_end,
            'credits_through' => $s->credits_through,
            'cancel_at_period_end' => $s->cancel_at_period_end,
        ])->values()->all();
    }

    private static function demoMode(): bool
    {
        return empty(config('services.razorpay.key_id')) || empty(config('services.razorpay.key_secret'));
    }
}
