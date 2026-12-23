<?php

use App\Http\Controllers\Api\InvoiceController;
use App\Http\Controllers\Api\TaxController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes - Nigerian Tax SaaS REST API
|--------------------------------------------------------------------------
| All routes protected by Sanctum token authentication.
| Base URL: /api/v1
*/

Route::prefix('v1')->middleware(['auth:sanctum', 'tenant'])->group(function () {

    // ── Invoices ─────────────────────────────────────────────────────────────
    Route::prefix('invoices')->middleware(['plan:api_access', 'module:invoices'])->group(function () {
        Route::get('/',             [InvoiceController::class, 'index']);
        Route::post('/',            [InvoiceController::class, 'store']);
        Route::get('/summary',      [InvoiceController::class, 'summary']);
        Route::get('/{invoice}',    [InvoiceController::class, 'show']);
        Route::post('/{invoice}/payment', [InvoiceController::class, 'recordPayment']);
    });

    // ── Tax Engine ───────────────────────────────────────────────────────────
    Route::prefix('tax')->middleware('plan:api_access')->group(function () {
        Route::get('/compliance-dashboard', [TaxController::class, 'complianceDashboard']);
        Route::post('/vat/compute',         [TaxController::class, 'vatCompute']);
        Route::get('/vat/summary',          [TaxController::class, 'vatSummary']);
        Route::post('/wht/schedule',        [TaxController::class, 'whtSchedule']);
        Route::post('/cit/compute',         [TaxController::class, 'citCompute']);
    });

    // ── Auth Tokens ──────────────────────────────────────────────────────────
    Route::post('/auth/token', function (\Illuminate\Http\Request $request) {
        $request->validate([
            'email'    => 'required|email',
            'password' => 'required',
        ]);

        $user = \App\Models\User::where('email', $request->email)->first();

        // Same answer for every failure, so the response never says which accounts exist or why a login failed.
        $deny = fn () => response()->json(['message' => 'Invalid credentials.'], 401);

        if (!$user || !\Illuminate\Support\Facades\Hash::check($request->password, $user->getAuthPassword())) {
            return $deny();
        }

        // Platform admins, partner proxies and system accounts never use API tokens; deactivated users cannot either.
        if (!$user->is_active || $user->is_superadmin || $user->is_partner_proxy || $user->is_system) {
            return $deny();
        }

        $token = $user->createToken('api-token', ['*'], now()->addDays(90))->plainTextToken;

        return response()->json(['token' => $token, 'user' => $user]);
    })->withoutMiddleware(['auth:sanctum', 'tenant'])->middleware('throttle:api-login');

    Route::delete('/auth/token', function (\Illuminate\Http\Request $request) {
        $request->user()->currentAccessToken()->delete();
        return response()->json(['message' => 'Token revoked.']);
    });
});
