<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RefreshSanctumTokenExpiration
{
    /**
     * Refresh the authenticated Sanctum token expiration to implement sliding TTL.
     *
     * Normal login token: 1 hour since last use.
     * Remember-me token: 30 days since last use.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_if($user?->banned_at !== null, 403, 'Аккаунт заблокирован.');
        $token = $user?->currentAccessToken();

        if ($token !== null) {
            if ($user->last_seen_at === null || $user->last_seen_at->lte(now()->subMinute())) {
                $user->forceFill(['last_seen_at' => now()])->saveQuietly();
            }

            $abilities = is_array($token->abilities) ? $token->abilities : [];
            $remember = in_array('remember', $abilities, true);
            $ttlMinutes = $remember
                ? (int) config('sanctum.remember_me_ttl_minutes', 43_200)
                : (int) config('sanctum.session_ttl_minutes', 60);

            $token->forceFill([
                'expires_at' => now()->addMinutes($ttlMinutes),
            ])->save();
        }

        return $next($request);
    }
}

