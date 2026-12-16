<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * Admits only a bearer token whose sole ability is metrics:read and whose owner is,
 * right now, an active superadmin. A general API token (ability "*") is refused.
 */
class MetricsTokenMiddleware
{
    public const ABILITY = 'metrics:read';

    public function handle(Request $request, Closure $next): Response
    {
        $token = ($plain = $request->bearerToken()) ? PersonalAccessToken::findToken($plain) : null;
        $owner = $token?->tokenable;

        $allowed = $token
            && $token->abilities === [self::ABILITY]
            && ! $token->expires_at?->isPast()
            && $owner instanceof User
            && $owner->is_active
            && $owner->isSuperAdmin();

        if (! $allowed) {
            return response()->json(['message' => 'Unauthorized.'], 401);
        }

        $token->forceFill(['last_used_at' => now()])->save();

        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
