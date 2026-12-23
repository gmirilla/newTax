<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Enforces the per-user module switches an admin sets under Team (User::MODULE_LIST),
 * on routes that have no plan feature of their own (invoices, expenses, reports).
 */
class RequiresModuleAccess
{
    public function handle(Request $request, Closure $next, string $module): Response
    {
        $user = $request->user();

        // Same exception as RequiresPlan: a superadmin impersonating a company.
        if (session()->has('superadmin_id')) {
            return $next($request);
        }

        if (! $user || ! $user->canAccess($module)) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'You do not have access to this module. Contact your account admin.'], 403);
            }

            return redirect()->route('dashboard')->with('error', 'You do not have access to this module. Contact your account admin.');
        }

        return $next($request);
    }
}
