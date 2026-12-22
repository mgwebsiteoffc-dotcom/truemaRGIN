<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class TokenAuth
{
    /**
     * Accept either:
     *  - Authorization: Bearer <uid>.<exp>.<hmac>  (7-day signed token, survives proxies)
     *  - an existing Laravel session
     */
    public function handle(Request $request, Closure $next, ?string $optional = null): Response
    {
        $header = (string) $request->header('Authorization', '');
        if (str_starts_with($header, 'Bearer ')) {
            $uid = $this->checkToken(trim(substr($header, 7)));
            if ($uid) {
                $user = User::find($uid);
                if ($user) {
                    Auth::setUser($user);
                    $request->attributes->set('uid', $user->id);
                }
            }
        }

        if (!$request->attributes->get('uid') && Auth::check()) {
            $request->attributes->set('uid', Auth::id());
        }

        if (!$request->attributes->get('uid') && $optional !== 'optional') {
            return response()->json(['error' => 'Please login first', 'need_login' => true], 401);
        }

        return $next($request);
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
        $expected = substr(hash_hmac('sha256', $uid . '.' . $exp, config('app.key')), 0, 32);
        return hash_equals($expected, $sig) ? $uid : null;
    }
}
