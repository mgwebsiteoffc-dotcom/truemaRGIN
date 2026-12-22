<?php

namespace App\Http\Controllers;

use App\Models\Subscription;
use App\Models\Workspace;
use App\Support\TrueMargin;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class BillingController extends Controller
{
    private function wid(Request $request): string
    {
        return $this->requireWorkspace($request);
    }

    public function plans(Request $request): JsonResponse
    {
        $wid = $this->wid($request);
        $current = TrueMargin::getPlan($wid);
        $plans = [];
        foreach (TrueMargin::PLANS as $key => $p) {
            $plans[] = array_merge(['key' => $key, 'current' => $key === $current], $p);
        }

        return response()->json([
            'plans' => $plans,
            'current_plan' => $current,
            'demo_mode' => self::demoMode(),
            'razorpay_key_id' => env('RAZORPAY_KEY_ID', '') ?: 'rzp_test_demo',
        ]);
    }

    public function status(Request $request): JsonResponse
    {
        $wid = $this->wid($request);
        $plan = TrueMargin::getPlan($wid);
        $sub = Subscription::where('workspace_id', $wid)->first();

        return response()->json([
            'plan' => $plan,
            'plan_name' => TrueMargin::PLANS[$plan]['name'],
            'price_paise' => TrueMargin::PLANS[$plan]['price_paise'],
            'status' => $sub?->status ?? 'active',
            'allowed_platforms' => TrueMargin::allowedPlatforms($plan),
            'limits' => TrueMargin::PLANS[$plan],
            'usage' => TrueMargin::planUsage($wid),
            'demo_mode' => self::demoMode(),
            'next_billing' => '19 Jan 2026',
        ]);
    }

    public function checkout(Request $request): JsonResponse
    {
        $plan = (string) $request->input('plan', 'pro');
        if (!array_key_exists($plan, TrueMargin::PLANS)) {
            return response()->json(['error' => 'Invalid plan'], 400);
        }
        $wid = $this->wid($request);
        $amount = TrueMargin::PLANS[$plan]['price_paise'];

        if (self::demoMode()) {
            $orderId = 'order_demo_' . Str::random(12);
            Subscription::where('workspace_id', $wid)->update(['razorpay_order_id' => $orderId]);

            return response()->json([
                'ok' => true,
                'demo_mode' => true,
                'order_id' => $orderId,
                'amount_paise' => $amount,
                'plan' => $plan,
                'message' => 'Demo checkout: no real payment taken. Click Pay to activate plan.',
            ]);
        }

        $auth = base64_encode(env('RAZORPAY_KEY_ID') . ':' . env('RAZORPAY_KEY_SECRET'));
        $payload = json_encode([
            'amount' => $amount,
            'currency' => 'INR',
            'receipt' => 'tm_' . substr($wid, 0, 8) . '_' . $plan,
            'notes' => ['plan' => $plan, 'workspace' => $wid],
        ]);
        $res = @file_get_contents('https://api.razorpay.com/v1/orders', false, stream_context_create([
            'http' => ['method' => 'POST', 'header' => "Content-Type: application/json\r\nAuthorization: Basic $auth", 'content' => $payload, 'timeout' => 15],
        ]));
        $order = json_decode((string) $res, true);
        if (!$res || empty($order['id'])) {
            return response()->json(['error' => 'Razorpay order failed: ' . (is_array($order) ? json_encode($order) : (string) $res)], 500);
        }
        Subscription::where('workspace_id', $wid)->update(['razorpay_order_id' => $order['id']]);

        return response()->json([
            'ok' => true,
            'demo_mode' => false,
            'order_id' => $order['id'],
            'amount_paise' => $amount,
            'plan' => $plan,
            'key_id' => env('RAZORPAY_KEY_ID'),
        ]);
    }

    public function verify(Request $request): JsonResponse
    {
        $plan = (string) $request->input('plan', 'pro');
        if (!array_key_exists($plan, TrueMargin::PLANS)) {
            return response()->json(['error' => 'Invalid plan'], 400);
        }
        $wid = $this->wid($request);

        if (self::demoMode()) {
            // Never a value from the request: a real-looking id would count as a paid plan.
            $paymentId = 'pay_demo_' . Str::random(12);
            Subscription::where('workspace_id', $wid)->update([
                'plan' => $plan,
                'status' => 'active',
                'razorpay_payment_id' => $paymentId,
            ]);
            Workspace::where('id', $wid)->update(['plan' => $plan, 'plan_status' => 'active']);

            return response()->json(['ok' => true, 'plan' => $plan, 'message' => 'Plan activated: ' . TrueMargin::PLANS[$plan]['name'] . '. Demo payment ' . $paymentId . '.']);
        }

        $orderId = (string) $request->input('razorpay_order_id', '');
        $paymentId = (string) $request->input('razorpay_payment_id', '');
        $signature = (string) $request->input('razorpay_signature', '');

        $sub = Subscription::where('workspace_id', $wid)->first();

        // The order must be the one we created for this workspace.
        if ($sub && $sub->razorpay_order_id && $sub->razorpay_order_id !== $orderId) {
            return response()->json(['error' => 'This payment does not belong to your account'], 400);
        }

        $expected = hash_hmac('sha256', $orderId . '|' . $paymentId, (string) env('RAZORPAY_KEY_SECRET'));
        if ($orderId === '' || $paymentId === '' || !hash_equals($expected, $signature)) {
            return response()->json(['error' => 'Payment verification failed'], 400);
        }
        Subscription::where('workspace_id', $wid)->update([
            'plan' => $plan,
            'status' => 'active',
            'razorpay_payment_id' => $paymentId,
        ]);
        Workspace::where('id', $wid)->update(['plan' => $plan, 'plan_status' => 'active']);

        return response()->json(['ok' => true, 'plan' => $plan, 'message' => 'Payment verified. Plan activated: ' . TrueMargin::PLANS[$plan]['name'] . '.']);
    }

    private static function demoMode(): bool
    {
        return empty(env('RAZORPAY_KEY_ID')) || empty(env('RAZORPAY_KEY_SECRET'));
    }
}
