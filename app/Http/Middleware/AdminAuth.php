<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Accepts a signed Bearer token whose user has is_admin = 1.
 */
class AdminAuth
{
    public function handle(Request $request, Closure $next): Response
    {
        $header = (string) $request->header('Authorization', '');
        $uid = null;

        if (str_starts_with($header, 'Bearer ')) {
            $uid = $this->checkToken(trim(substr($header, 7)));
        }

        if (!$uid && Auth::check()) {
            $uid = Auth::id();
        }

        $user = $uid ? User::find($uid) : null;

        if (!$user || (int) $user->is_admin !== 1) {
            return response()->json(['error' => 'Admin access only'], 403);
        }

        Auth::setUser($user);
        $request->attributes->set('uid', $user->id);
        $request->attributes->set('is_admin', true);

        return $next($request);
    }

    /**
     * Check a token without issuing a response. Used by the "back to admin" call.
     */
    public function validToken(string $token): bool
    {
        $uid = $this->checkToken($token);
        if (!$uid) {
            return false;
        }
        $user = User::find($uid);

        return $user && (int) $user->is_admin === 1;
    }

    private function checkToken(string $token): ?string
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            return null;
        }
        [$uid, $exp, $sig] = $parts;
        if ((int) $exp < time()) {
            return null;
        }
        $expected = substr(hash_hmac('sha256', $uid . '.' . $exp, (string) config('app.key')), 0, 32);

        return hash_equals($expected, $sig) ? $uid : null;
    }
}
