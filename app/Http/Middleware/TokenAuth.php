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

        if (! $request->attributes->get('uid') && Auth::check()) {
            $request->attributes->set('uid', Auth::id());
        }

        // During an admin impersonation the browser sends the brand token as
        // Authorization and the validated admin token separately. This lets
        // the server distinguish an admin review from a brand's own purchase
        // gate without trusting a client-supplied role flag.
        $adminToken = trim((string) $request->header('X-Admin-Token', ''));
        $uid = $request->attributes->get('uid');
        if ($adminToken !== '' && $uid) {
            $admin = $this->adminUser($adminToken);
            $brand = User::find($uid);
            if ($admin && $brand && (int) $brand->is_admin !== 1) {
                $request->attributes->set('admin_uid', $admin->id);
            }
        }

        // Impersonation is for reviewing existing data, not for changing the
        // brand's records or starting paid/provider actions. The admin panel
        // uses AdminAuth and remains fully available for those changes.
        if ($request->attributes->get('admin_uid') && ! in_array($request->method(), ['GET', 'HEAD'], true)) {
            return response()->json([
                'error' => 'Super-admin review is read-only. Return to the admin panel to make changes.',
            ], 403);
        }

        if (! $uid && $optional !== 'optional') {
            return response()->json(['error' => 'Please login first', 'need_login' => true], 401);
        }

        return $next($request);
    }

    private function adminUser(string $token): ?User
    {
        $uid = $this->checkToken($token);
        $user = $uid ? User::find($uid) : null;

        return $user && (int) $user->is_admin === 1 ? $user : null;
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
        $expected = substr(hash_hmac('sha256', $uid.'.'.$exp, config('app.key')), 0, 32);

        return hash_equals($expected, $sig) ? $uid : null;
    }
}
