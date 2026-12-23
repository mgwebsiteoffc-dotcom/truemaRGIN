<?php

namespace App\Http\Controllers;

use App\Http\Middleware\AdminAuth;
use App\Models\Alert;
use App\Models\ChargeEntry;
use App\Models\DigestLog;
use App\Models\ImportJob;
use App\Models\Payout;
use App\Models\PriceCreditAccount;
use App\Models\PriceCreditAdjustment;
use App\Models\Product;
use App\Models\Store;
use App\Models\Subscription;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Competitors\PriceSources;
use App\Support\Competitors\PriceTracker;
use App\Support\TrueMargin;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class SuperadminController extends Controller
{
    public function __construct(private PriceTracker $tracker) {}

    /**
     * Admin login. The same email/password box as a brand owner, but the
     * account must have is_admin = 1.
     */
    public function login(Request $request): JsonResponse
    {
        $email = strtolower(trim((string) $request->input('email', '')));
        $pw = (string) $request->input('password', '');

        $user = User::where('email', $email)->first();
        if (! $user || ! hash_equals((string) $user->password_hash, hash('sha256', $pw))) {
            return response()->json(['error' => 'Wrong email or password'], 401);
        }
        if ((int) $user->is_admin !== 1) {
            return response()->json(['error' => 'This account is not an admin'], 403);
        }

        return response()->json([
            'ok' => true,
            'email' => $user->email,
            'name' => $user->name,
            'brand' => 'TrueMargin Admin',
            'is_admin' => true,
            'token' => $this->makeToken($user->id),
        ]);
    }

    public function stats(Request $request): JsonResponse
    {
        $workspaces = Workspace::all();
        $subs = Subscription::all();

        $planCounts = [];
        foreach (TrueMargin::PLANS as $key => $_) {
            $planCounts[$key] = 0;
        }
        $monthly = 0;
        foreach ($subs as $sub) {
            $plan = TrueMargin::getPlan($sub->workspace_id);
            $planCounts[$plan] = ($planCounts[$plan] ?? 0) + 1;
            if (($sub->status ?? 'active') === 'active') {
                $monthly += TrueMargin::PLANS[$plan]['price_paise'];
            }
        }

        $suspended = (clone $workspaces)->where('plan_status', 'suspended')->count();

        return response()->json([
            'brands' => $workspaces->count(),
            'active_brands' => $workspaces->count() - $suspended,
            'suspended_brands' => $suspended,
            'plan_counts' => $planCounts,
            'monthly_revenue_paise' => $monthly,
            'total_sales_paise' => (int) ChargeEntry::where('charge_type', 'gross_sales')->sum('amount_paise'),
            'open_alerts' => Alert::where('state', 'open')->count(),
            'import_jobs' => ImportJob::where('status', 'loaded')->count(),
            'digest_sends' => DigestLog::count(),
            'plans' => TrueMargin::PLANS,
        ]);
    }

    public function brands(Request $request): JsonResponse
    {
        $q = strtolower(trim((string) $request->input('q', '')));
        $plan = strtolower(trim((string) $request->input('plan', '')));

        $rows = Workspace::query()
            ->with('user')
            ->orderByDesc('created_at')
            ->get()
            ->map(function (Workspace $ws) {
                // All charge types net out to what the brand actually kept.
                $sales = (int) ChargeEntry::where('workspace_id', $ws->id)
                    ->where('charge_type', 'gross_sales')
                    ->sum('amount_paise');
                $kept = (int) ChargeEntry::where('workspace_id', $ws->id)
                    ->sum('amount_paise');

                return [
                    'id' => $ws->id,
                    'brand_name' => $ws->brand_name,
                    'owner_name' => $ws->user?->name ?? '',
                    'email' => $ws->user?->email ?? '',
                    'plan' => TrueMargin::getPlan($ws->id),
                    'plan_status' => $ws->plan_status ?? 'active',
                    'stores' => Store::where('workspace_id', $ws->id)->count(),
                    'open_alerts' => Alert::where('workspace_id', $ws->id)->where('state', 'open')->count(),
                    'sales_paise' => $sales,
                    'kept_paise' => $kept,
                    'per100' => $sales ? round($kept / $sales * 100, 1) : 0,
                    'created_at' => optional($ws->created_at)->toDateString(),
                    'last_login' => $ws->user?->updated_at?->toDateTimeString(),
                    'price_credits' => $this->tracker->usage($ws->id),
                ];
            });

        if ($q !== '') {
            $rows = $rows->filter(function ($r) use ($q) {
                return str_contains(strtolower($r['brand_name']), $q)
                    || str_contains(strtolower($r['email']), $q)
                    || str_contains(strtolower($r['owner_name']), $q);
            })->values();
        }

        if ($plan !== '') {
            $rows = $rows->filter(fn ($r) => $r['plan'] === $plan)->values();
        }

        return response()->json(['data' => $rows, 'total' => $rows->count()]);
    }

    public function brand(Request $request, string $id): JsonResponse
    {
        $ws = Workspace::find($id);
        if (! $ws) {
            return response()->json(['error' => 'Brand not found'], 404);
        }
        $user = User::find($ws->user_id);
        $sub = Subscription::where('workspace_id', $id)->first();

        return response()->json([
            'id' => $ws->id,
            'brand_name' => $ws->brand_name,
            'owner_name' => $user?->name ?? '',
            'email' => $user?->email ?? '',
            'plan' => TrueMargin::getPlan($id),
            'plan_status' => $ws->plan_status ?? 'active',
            'subscription' => $sub?->toArray(),
            'stores' => Store::where('workspace_id', $id)->count(),
            'products' => Product::where('workspace_id', $id)->count(),
            'payouts' => Payout::where('workspace_id', $id)->count(),
            'created_at' => optional($ws->created_at)->toDateTimeString(),
            'price_credits' => $this->tracker->usage($id),
            'credit_adjustments' => PriceCreditAdjustment::where('workspace_id', $id)
                ->latest('created_at')->limit(10)->get(),
        ]);
    }

    /**
     * Log in as a brand. Returns a normal brand token; the caller keeps the
     * admin token separately so it can switch back.
     */
    public function impersonate(Request $request, string $id): JsonResponse
    {
        $ws = Workspace::find($id);
        if (! $ws) {
            return response()->json(['error' => 'Brand not found'], 404);
        }
        $user = User::find($ws->user_id);
        if (! $user) {
            return response()->json(['error' => 'This brand has no login account'], 404);
        }
        if ($ws->plan_status === 'suspended') {
            return response()->json(['error' => 'This brand is suspended. Activate it first.'], 409);
        }

        return response()->json([
            'ok' => true,
            'token' => $this->makeToken($user->id),
            'email' => $user->email,
            'name' => $user->name,
            'brand' => $ws->brand_name,
            'workspace_id' => $ws->id,
            'plan' => TrueMargin::getPlan($ws->id),
        ]);
    }

    public function setPlan(Request $request, string $id): JsonResponse
    {
        $plan = (string) $request->input('plan', '');
        if (! array_key_exists($plan, TrueMargin::PLANS)) {
            return response()->json(['error' => 'Invalid plan'], 400);
        }
        $ws = Workspace::find($id);
        if (! $ws) {
            return response()->json(['error' => 'Brand not found'], 404);
        }

        $sub = Subscription::firstOrNew(['workspace_id' => $id]);
        $sub->plan = $plan;
        // Activating a trial is allowed, but changing a plan must not undo a
        // deliberate suspension. Use the status endpoint to activate it.
        $status = $ws->plan_status === 'suspended' ? 'suspended' : 'active';
        $sub->status = $status;
        // A plan given by the admin counts as paid, e.g. after a bank transfer.
        if (! PriceSources::isPaid($id)) {
            $sub->razorpay_payment_id = 'set_by_admin';
        }
        $sub->save();
        $ws->update(['plan' => $plan, 'plan_status' => $status]);

        return response()->json(['ok' => true, 'message' => 'Plan changed to '.TrueMargin::PLANS[$plan]['name'].' for '.$ws->brand_name]);
    }

    /**
     * Change a brand's monthly price-check allowance. This is an internal
     * allowance, not a balance on QuickCommerceAPI's external account.
     */
    public function adjustCredits(Request $request, string $id): JsonResponse
    {
        $ws = Workspace::find($id);
        if (! $ws) {
            return response()->json(['error' => 'Brand not found'], 404);
        }

        $validator = Validator::make($request->all(), [
            'amount' => ['required', 'integer', 'between:-1000000,1000000', 'not_in:0'],
            'reason' => 'required|string|max:255',
        ]);
        if ($validator->fails()) {
            return response()->json(['error' => $validator->errors()->first()], 400);
        }

        $amount = (int) $request->input('amount');
        $usage = $this->tracker->usage($id);
        $newLimit = $usage['limit'] + $amount;

        if ($newLimit < $usage['used']) {
            return response()->json([
                'error' => 'The allowance cannot be below the '.$usage['used'].' credits already used this month.',
            ], 400);
        }
        if ($newLimit < 0) {
            return response()->json(['error' => 'The credit allowance cannot be negative.'], 400);
        }

        $adminId = (string) $request->attributes->get('uid');
        $reason = trim((string) $request->input('reason'));

        DB::transaction(function () use ($id, $amount, $usage, $newLimit, $adminId, $reason) {
            PriceCreditAccount::updateOrCreate(
                ['workspace_id' => $id],
                ['credit_limit' => $newLimit, 'updated_by' => $adminId]
            );
            PriceCreditAdjustment::create([
                'id' => (string) Str::uuid(),
                'workspace_id' => $id,
                'admin_user_id' => $adminId,
                'amount' => $amount,
                'previous_limit' => $usage['limit'],
                'new_limit' => $newLimit,
                'reason' => $reason,
            ]);
        });

        return response()->json([
            'ok' => true,
            'message' => 'Price credit allowance changed to '.number_format($newLimit).' for '.$ws->brand_name,
            'usage' => $this->tracker->usage($id),
        ]);
    }

    public function setStatus(Request $request, string $id): JsonResponse
    {
        $status = (string) $request->input('status', '');
        if (! in_array($status, ['active', 'suspended'], true)) {
            return response()->json(['error' => 'Invalid status'], 400);
        }
        $ws = Workspace::find($id);
        if (! $ws) {
            return response()->json(['error' => 'Brand not found'], 404);
        }

        $ws->update(['plan_status' => $status]);

        // Keep the subscription status in step with the workspace: the admin
        // stats count active subscriptions as recurring revenue, and the brand
        // billing page reads this same field.
        Subscription::where('workspace_id', $id)->update(['status' => $status]);

        return response()->json(['ok' => true, 'message' => $ws->brand_name.' is now '.$status]);
    }

    /**
     * Stop impersonating: hand the admin its own token back.
     */
    public function leave(Request $request): JsonResponse
    {
        $adminToken = (string) $request->header('X-Admin-Token', '');
        if ($adminToken === '' || ! (new AdminAuth)->validToken($adminToken)) {
            return response()->json(['error' => 'Admin token missing or invalid'], 403);
        }

        return response()->json([
            'ok' => true,
            'token' => $adminToken,
            'is_admin' => true,
        ]);
    }

    private function makeToken(string $uid): string
    {
        $exp = time() + 7 * 86400;

        return $uid.'.'.$exp.'.'.substr(hash_hmac('sha256', $uid.'.'.$exp, (string) config('app.key')), 0, 32);
    }
}
