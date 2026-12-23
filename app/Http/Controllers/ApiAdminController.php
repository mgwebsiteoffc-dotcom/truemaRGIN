<?php

namespace App\Http\Controllers;

use App\Models\ApiPlan;
use App\Models\ApiPurchase;
use App\Models\ApiSetting;
use App\Models\ApiSubscription;
use App\Models\ContactMessage;
use App\Support\ApiPricing;
use App\Support\Competitors\PriceSourceException;
use App\Support\QuickCommerceApiClient;
use App\Support\RazorpayApi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

class ApiAdminController extends Controller
{
    public function __construct(private ApiPricing $pricing, private RazorpayApi $razorpay) {}

    public function index(): JsonResponse
    {
        return response()->json([
            'settings' => $this->pricing->settings(),
            'plans' => $this->pricing->plans(),
            'messages' => ContactMessage::latest('created_at')->limit(50)->get(),
            'purchases' => ApiPurchase::with('workspace.user')->latest('created_at')->limit(50)->get(),
            'subscriptions' => ApiSubscription::with('workspace.user')->latest('created_at')->limit(50)->get(),
        ]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $data = $request->validate([
            'api_key' => 'sometimes|nullable|string|max:500',
            'clear_api_key' => 'sometimes|boolean',
            'provider_cost_paise_per_credit' => 'sometimes|required|integer|min:0|max:1000000',
            'markup_paise_per_credit' => 'sometimes|required|integer|min:0|max:1000000',
            'gst_percent' => 'sometimes|required|numeric|between:0,100',
            'prices_include_gst' => 'sometimes|boolean',
            'enabled' => 'sometimes|boolean',
        ]);

        $row = ApiSetting::firstOrNew(['id' => 1]);
        foreach (['provider_cost_paise_per_credit', 'markup_paise_per_credit', 'gst_percent', 'prices_include_gst', 'enabled'] as $field) {
            if (array_key_exists($field, $data)) {
                $row->{$field} = $data[$field];
            } elseif (! $row->exists) {
                $row->{$field} = match ($field) {
                    'provider_cost_paise_per_credit' => 20,
                    'markup_paise_per_credit' => 10,
                    'gst_percent' => 18,
                    'prices_include_gst' => true,
                    'enabled' => true,
                };
            }
        }
        if ($request->boolean('clear_api_key')) {
            $row->api_key = null;
        } elseif (isset($data['api_key']) && trim($data['api_key']) !== '') {
            $row->api_key = Crypt::encryptString(trim($data['api_key']));
        }
        $row->save();

        return response()->json([
            'ok' => true,
            'settings' => $this->pricing->settings(),
            'plans' => $this->pricing->plans(),
        ]);
    }

    public function storePlan(Request $request): JsonResponse
    {
        $data = $this->planInput($request);
        $plan = ApiPlan::create($data + ['id' => (string) Str::uuid()]);

        return response()->json(['ok' => true, 'plan' => $this->pricing->planArray($plan)], 201);
    }

    public function updatePlan(Request $request, string $id): JsonResponse
    {
        $plan = ApiPlan::find($id);
        if (! $plan) {
            return response()->json(['error' => 'API plan not found'], 404);
        }
        $plan->fill($this->planInput($request));
        $plan->save();

        return response()->json(['ok' => true, 'plan' => $this->pricing->planArray($plan)]);
    }

    /** Deactivate instead of deleting so purchase snapshots and history remain intact. */
    public function destroyPlan(string $id): JsonResponse
    {
        $plan = ApiPlan::find($id);
        if (! $plan) {
            return response()->json(['error' => 'API plan not found'], 404);
        }
        $plan->update(['active' => false]);

        return response()->json(['ok' => true, 'plan' => $this->pricing->planArray($plan)]);
    }

    public function messages(): JsonResponse
    {
        return response()->json(['messages' => ContactMessage::latest('created_at')->get()]);
    }

    public function updateMessage(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['status' => 'required|in:new,read,replied']);
        $message = ContactMessage::find($id);
        if (! $message) {
            return response()->json(['error' => 'Message not found'], 404);
        }
        $message->update(['status' => $data['status']]);

        return response()->json(['ok' => true, 'message' => $message]);
    }

    public function purchases(): JsonResponse
    {
        return response()->json([
            'purchases' => ApiPurchase::with('workspace.user')->latest('created_at')->get(),
        ]);
    }

    public function fulfill(Request $request, string $id): JsonResponse
    {
        $data = $request->validate([
            'fulfillment_status' => 'required|in:pending,fulfilled,cancelled',
            'provider_reference' => 'nullable|string|max:255',
        ]);
        $purchase = ApiPurchase::find($id);
        if (! $purchase) {
            return response()->json(['error' => 'API purchase not found'], 404);
        }
        if ($data['fulfillment_status'] === 'fulfilled' && $purchase->status !== 'paid') {
            return response()->json(['error' => 'Verify the API payment before marking fulfillment complete'], 409);
        }
        if ($data['fulfillment_status'] === 'fulfilled' && $purchase->fulfillment_status === 'fulfilled') {
            return response()->json(['ok' => true, 'purchase' => $purchase]);
        }
        $purchase->update([
            'fulfillment_status' => $data['fulfillment_status'],
            'provider_reference' => $data['provider_reference'] ?? $purchase->provider_reference,
        ]);

        return response()->json(['ok' => true, 'purchase' => $purchase]);
    }

    public function subscriptions(): JsonResponse
    {
        return response()->json([
            'subscriptions' => ApiSubscription::with('workspace.user')->latest('created_at')->get(),
        ]);
    }

    public function updateSubscription(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['status' => 'required|in:pending,active,cancelled,expired']);
        $subscription = ApiSubscription::find($id);
        if (! $subscription) {
            return response()->json(['error' => 'API subscription not found'], 404);
        }
        if ($data['status'] === 'cancelled' && $subscription->razorpay_subscription_id
            && config('services.razorpay.key_id') && config('services.razorpay.key_secret')) {
            try {
                $this->razorpay->cancelSubscription($subscription->razorpay_subscription_id);
            } catch (\RuntimeException $e) {
                report($e);

                return response()->json(['error' => 'Razorpay could not cancel the subscription. Please try again.'], 502);
            }
            $subscription->update([
                'status' => $subscription->current_period_end && $subscription->current_period_end->isFuture() ? 'active' : 'expired',
                'cancel_at_period_end' => true,
                'provider_status' => 'cancelled',
            ]);

            return response()->json(['ok' => true, 'subscription' => $subscription]);
        }
        $subscription->update([
            'status' => $data['status'],
            'cancel_at_period_end' => false,
            'provider_status' => $data['status'],
        ]);

        return response()->json(['ok' => true, 'subscription' => $subscription]);
    }

    /** External provider wallet: read-only and deliberately separate from both ledgers. */
    public function providerCredits(): JsonResponse
    {
        try {
            $data = (new QuickCommerceApiClient($this->pricing->apiKey(false)))->credits();

            return response()->json([
                'external_balance' => $data,
                'note' => 'QuickCommerceAPI external wallet only. This does not change TrueMargin price-check credits or customer API-credit ledgers.',
            ]);
        } catch (PriceSourceException $e) {
            return response()->json(['error' => $e->getMessage()], 503);
        }
    }

    public function providerPlatforms(): JsonResponse
    {
        try {
            $data = (new QuickCommerceApiClient($this->pricing->apiKey(false)))->supportedPlatforms();

            return response()->json($data);
        } catch (PriceSourceException $e) {
            return response()->json(['error' => $e->getMessage()], 503);
        }
    }

    private function planInput(Request $request): array
    {
        $data = $request->validate([
            'kind' => 'required|in:credit_pack,monthly',
            'name' => 'required|string|max:120',
            'description' => 'sometimes|nullable|string|max:2000',
            'credits' => 'required|integer|min:1|max:1000000',
            'provider_price_paise' => 'sometimes|nullable|integer|min:0|max:100000000',
            'validity_days' => 'required|integer|min:1|max:3650',
            'markup_type' => 'required|in:fixed,percent',
            'markup_paise_per_credit' => 'required_if:markup_type,fixed|nullable|integer|min:0|max:1000000',
            'markup_percent' => 'required_if:markup_type,percent|nullable|numeric|between:0,1000',
            'is_estimate' => 'sometimes|boolean',
            'active' => 'sometimes|boolean',
            'sort_order' => 'sometimes|integer',
        ]);
        $data['description'] = $data['description'] ?? null;
        $data['provider_price_paise'] = $data['provider_price_paise'] ?? null;
        $data['is_estimate'] = $request->boolean('is_estimate');
        $data['active'] = $request->has('active') ? $request->boolean('active') : true;
        $data['sort_order'] = (int) ($data['sort_order'] ?? 0);
        if ($data['markup_type'] === 'fixed') {
            $data['markup_percent'] = null;
        } else {
            $data['markup_paise_per_credit'] = null;
        }

        return $data;
    }
}
