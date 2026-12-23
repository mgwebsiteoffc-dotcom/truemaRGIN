<?php

namespace App\Http\Controllers;

use App\Models\Subscription;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    public function makeToken(string $uid): string
    {
        $exp = time() + 7 * 86400;

        return $uid.'.'.$exp.'.'.substr(hash_hmac('sha256', $uid.'.'.$exp, config('app.key')), 0, 32);
    }

    public function signup(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => 'required|email|max:190',
            'password' => 'required|min:6|max:255',
            'name' => 'nullable|string|max:120',
            'brand' => 'nullable|string|max:120',
        ]);

        $email = strtolower(trim($data['email']));
        if (User::where('email', $email)->exists()) {
            return response()->json(['error' => 'Account already exists. Please login.'], 400);
        }

        $uid = (string) Str::uuid();
        $wid = (string) Str::uuid();
        $brand = $data['brand'] ?? 'My Brand';

        DB::transaction(function () use ($uid, $wid, $email, $data, $brand) {
            User::create([
                'id' => $uid,
                'email' => $email,
                'password_hash' => hash('sha256', $data['password']),
                'name' => $data['name'] ?? 'Owner',
            ]);

            // Registration creates an empty, non-paid Starter trial. Channels,
            // demo records and connected integrations are added by the brand.
            Workspace::create([
                'id' => $wid,
                'user_id' => $uid,
                'brand_name' => $brand,
                'plan' => 'starter',
                'plan_status' => 'trial',
            ]);
            Subscription::create([
                'id' => (string) Str::uuid(),
                'workspace_id' => $wid,
                'plan' => 'starter',
                'status' => 'trial',
            ]);
        });

        // Do not issue a token or log the user in here. The brand explicitly
        // signs in afterwards through the direct-login endpoint.
        return response()->json([
            'ok' => true,
            'requires_login' => true,
            'email' => $email,
            'name' => $data['name'] ?? 'Owner',
            'brand' => $brand,
            'workspace' => ['plan' => 'starter', 'status' => 'trial'],
            'message' => 'Your empty Starter trial workspace is ready. Sign in with your email and password to continue.',
        ], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $email = strtolower(trim((string) $request->input('email', '')));
        $pw = (string) $request->input('password', '');

        $user = User::where('email', $email)->where('password_hash', hash('sha256', $pw))->first();
        if (! $user) {
            return response()->json(['error' => 'Wrong email or password'], 401);
        }
        if ((int) $user->is_admin === 1) {
            return response()->json(['error' => 'Super-admins must use the platform admin sign in.'], 403);
        }

        $ws = Workspace::where('user_id', $user->id)->first();
        Auth::login($user);

        return response()->json([
            'ok' => true,
            'email' => $email,
            'name' => $user->name,
            'brand' => $ws?->brand_name ?? 'My Brand',
            'workspace_id' => $ws?->id,
            'plan' => $ws?->plan ?? 'starter',
            'plan_status' => $ws?->plan_status ?? 'trial',
            'suspended' => $ws && ($ws->plan_status === 'suspended'),
            'is_admin' => false,
            'token' => $this->makeToken($user->id),
        ]);
    }

    public function demo(Request $request): JsonResponse
    {
        $user = User::where('email', 'demo@truemargin.in')->first();
        if (! $user) {
            return response()->json(['error' => 'Demo account not ready. Please signup.'], 400);
        }
        $ws = Workspace::where('user_id', $user->id)->first();
        Auth::login($user);

        return response()->json([
            'ok' => true,
            'email' => $user->email,
            'name' => $user->name,
            'brand' => $ws?->brand_name ?? 'GlowPure Naturals',
            'workspace_id' => $ws?->id,
            'plan' => $ws?->plan ?? 'pro',
            'plan_status' => $ws?->plan_status ?? 'active',
            'suspended' => $ws && ($ws->plan_status === 'suspended'),
            'is_admin' => false,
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
        if (! $uid) {
            return response()->json(['logged_in' => false]);
        }
        $user = User::find($uid);
        $ws = Workspace::where('user_id', $uid)->first();

        return response()->json([
            'logged_in' => true,
            'email' => $user?->email ?? '',
            'name' => $user?->name ?? '',
            'brand' => $ws?->brand_name ?? '',
            'workspace_id' => $ws?->id,
            'plan' => $ws?->plan ?? 'starter',
            'plan_status' => $ws?->plan_status ?? 'trial',
            'is_admin' => (int) ($user->is_admin ?? 0) === 1,
            'suspended' => $ws && ($ws->plan_status === 'suspended'),
        ]);
    }
}
