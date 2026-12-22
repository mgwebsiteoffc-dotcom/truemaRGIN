<?php

namespace App\Http\Controllers;

use App\Models\Channel;
use App\Models\DigestSubscription;
use App\Models\Subscription;
use App\Models\User;
use App\Models\Workspace;
use App\Support\TrueMargin;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    public function makeToken(string $uid): string
    {
        $exp = time() + 7 * 86400;

        return $uid . '.' . $exp . '.' . substr(hash_hmac('sha256', $uid . '.' . $exp, config('app.key')), 0, 32);
    }

    public function signup(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => 'required|email',
            'password' => 'required|min:6',
            'name' => 'nullable|string',
            'brand' => 'nullable|string',
        ]);

        $email = strtolower(trim($data['email']));
        if (User::where('email', $email)->exists()) {
            return response()->json(['error' => 'Account already exists. Please login.'], 400);
        }

        $uid = (string) Str::uuid();
        $wid = (string) Str::uuid();

        $user = User::create([
            'id' => $uid,
            'email' => $email,
            'password_hash' => hash('sha256', $data['password']),
            'name' => $data['name'] ?? 'Owner',
        ]);

        Workspace::create([
            'id' => $wid,
            'user_id' => $uid,
            'brand_name' => $data['brand'] ?? 'My Brand',
            'plan' => 'pro',
            'plan_status' => 'active',
        ]);

        foreach (TrueMargin::PLATFORMS as $p) {
            Channel::create(['id' => (string) Str::uuid(), 'workspace_id' => $wid, 'name' => $p, 'status' => 'connected', 'last_sync' => 'Just now']);
        }

        // Clone demo data if a demo workspace exists. Only that one: every other workspace
        // is a real brand's private data.
        $demoUser = User::where('email', 'demo@truemargin.in')->first();
        $demo = $demoUser ? Workspace::where('user_id', $demoUser->id)->first() : null;
        if ($demo) {
            $this->cloneWorkspace($demo->id, $wid);
        }

        Subscription::create(['id' => (string) Str::uuid(), 'workspace_id' => $wid, 'plan' => 'pro', 'status' => 'active']);
        DigestSubscription::create(['id' => (string) Str::uuid(), 'workspace_id' => $wid]);

        Auth::login($user);

        return response()->json([
            'ok' => true,
            'email' => $email,
            'name' => $user->name,
            'brand' => $data['brand'] ?? 'My Brand',
            'token' => $this->makeToken($uid),
        ]);
    }

    public function login(Request $request): JsonResponse
    {
        $email = strtolower(trim((string) $request->input('email', '')));
        $pw = (string) $request->input('password', '');

        $user = User::where('email', $email)->where('password_hash', hash('sha256', $pw))->first();
        if (!$user) {
            return response()->json(['error' => 'Wrong email or password'], 401);
        }
        $ws = Workspace::where('user_id', $user->id)->first();
        Auth::login($user);

        return response()->json([
            'ok' => true,
            'email' => $email,
            'name' => $user->name,
            'brand' => $ws?->brand_name ?? 'My Brand',
            'token' => $this->makeToken($user->id),
        ]);
    }

    public function demo(Request $request): JsonResponse
    {
        $user = User::where('email', 'demo@truemargin.in')->first();
        if (!$user) {
            return response()->json(['error' => 'Demo account not ready. Please signup.'], 400);
        }
        $ws = Workspace::where('user_id', $user->id)->first();
        Auth::login($user);

        return response()->json([
            'ok' => true,
            'email' => $user->email,
            'name' => $user->name,
            'brand' => $ws?->brand_name ?? 'GlowPure Naturals',
            'token' => $this->makeToken($user->id),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        Auth::guard('web')->logout();

        return response()->json(['ok' => true]);
    }

    public function me(Request $request): JsonResponse
    {
        $uid = $request->attributes->get('uid') ?: (Auth::check() ? Auth::id() : null);
        if (!$uid) {
            return response()->json(['logged_in' => false]);
        }
        $user = User::find($uid);
        $ws = Workspace::where('user_id', $uid)->first();

        return response()->json([
            'logged_in' => true,
            'email' => $user?->email ?? '',
            'name' => $user?->name ?? '',
            'brand' => $ws?->brand_name ?? '',
            'is_admin' => (int) ($user->is_admin ?? 0) === 1,
            'plan_status' => $ws?->plan_status ?? 'active',
            'suspended' => $ws && ($ws->plan_status === 'suspended'),
        ]);
    }

    private function cloneWorkspace(string $srcWid, string $dstWid): void
    {
        $srcChans = Channel::where('workspace_id', $srcWid)->get();
        $dstChans = Channel::where('workspace_id', $dstWid)->get();
        $chanIdToName = $srcChans->pluck('name', 'id')->all();
        $chanNameToId = $dstChans->pluck('id', 'name')->all();
        $fallback = $dstChans->first()?->id;

        $prodMap = [];
        foreach (\App\Models\Product::where('workspace_id', $srcWid)->get() as $r) {
            $nid = (string) Str::uuid();
            $prodMap[$r->id] = $nid;
            \App\Models\Product::create(['id' => $nid, 'workspace_id' => $dstWid, 'code' => $r->code, 'name' => $r->name, 'mrp_paise' => $r->mrp_paise, 'cost_paise' => $r->cost_paise]);
        }
        $storeMap = [];
        foreach (\App\Models\Store::where('workspace_id', $srcWid)->get() as $r) {
            $nid = (string) Str::uuid();
            $storeMap[$r->id] = $nid;
            $name = $r->channel_id ? ($chanIdToName[$r->channel_id] ?? null) : null;
            \App\Models\Store::create(['id' => $nid, 'workspace_id' => $dstWid, 'channel_id' => $name ? ($chanNameToId[$name] ?? $fallback) : $fallback, 'store_code' => $r->store_code, 'name' => $r->name, 'city' => $r->city]);
        }
        foreach (\App\Models\ChargeEntry::where('workspace_id', $srcWid)->get() as $r) {
            $name = $r->channel_id ? ($chanIdToName[$r->channel_id] ?? null) : null;
            \App\Models\ChargeEntry::create(['id' => (string) Str::uuid(), 'workspace_id' => $dstWid, 'channel_id' => $name ? ($chanNameToId[$name] ?? $fallback) : null, 'product_id' => $prodMap[$r->product_id] ?? null, 'store_id' => $storeMap[$r->store_id] ?? null, 'charge_type' => $r->charge_type, 'amount_paise' => $r->amount_paise, 'occurred_at' => $r->occurred_at, 'source' => $r->source, 'external_ref' => $r->external_ref]);
        }
        foreach (\App\Models\Inventory::where('workspace_id', $srcWid)->get() as $r) {
            \App\Models\Inventory::create(['id' => (string) Str::uuid(), 'workspace_id' => $dstWid, 'store_id' => $storeMap[$r->store_id] ?? null, 'product_id' => $prodMap[$r->product_id] ?? null, 'on_hand' => $r->on_hand, 'age_days' => $r->age_days, 'expiry_in_days' => $r->expiry_in_days, 'value_paise' => $r->value_paise, 'velocity_per_day' => $r->velocity_per_day]);
        }
        foreach (\App\Models\Payout::where('workspace_id', $srcWid)->get() as $r) {
            $name = $r->channel_id ? ($chanIdToName[$r->channel_id] ?? null) : null;
            \App\Models\Payout::create(['id' => (string) Str::uuid(), 'workspace_id' => $dstWid, 'channel_id' => $name ? ($chanNameToId[$name] ?? $fallback) : $fallback, 'period_label' => $r->period_label, 'expected_paise' => $r->expected_paise, 'actual_paise' => $r->actual_paise, 'reason' => $r->reason, 'due_date' => $r->due_date]);
        }
        // Competitor alerts belong to what a brand watches, and that is not copied.
        foreach (\App\Models\Alert::where('workspace_id', $srcWid)->where('category', '!=', 'competitor')->get() as $r) {
            \App\Models\Alert::create(['id' => (string) Str::uuid(), 'workspace_id' => $dstWid, 'severity' => $r->severity, 'category' => $r->category, 'title' => $r->title, 'detail' => $r->detail, 'action_text' => $r->action_text, 'owner' => $r->owner, 'state' => 'open']);
        }
    }
}
