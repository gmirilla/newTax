<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreFirsCredentialsRequest;
use App\Models\AuditLog;
use App\Models\TenantFirsCredential;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class FirsOnboardingController extends Controller
{
    /**
     * Show the NRS credential setup form.
     * If credentials already exist, the form is pre-populated (fields stay hidden
     * via $hidden on the model, so raw values are never exposed in the view).
     */
    public function showForm(Request $request): View
    {
        $tenant      = $request->user()->tenant;
        $credential  = TenantFirsCredential::where('tenant_id', $tenant->id)->first();
        $hasActive   = $credential?->is_active ?? false;

        return view('settings.firs', compact('credential', 'hasActive'));
    }

    /**
     * Persist (upsert) NRS credentials for the authenticated tenant.
     * Credentials are encrypted at rest via Laravel's 'encrypted' cast.
     */
    public function store(StoreFirsCredentialsRequest $request): RedirectResponse
    {
        $tenant = $request->user()->tenant;

        // Blank fields keep what is already stored; only typed-in values replace it.
        $changed = collect(['service_id', 'api_key', 'secret_key', 'public_key', 'certificate'])
            ->filter(fn ($field) => filled($request->input($field)))
            ->values();

        $credential = TenantFirsCredential::firstOrNew(['tenant_id' => $tenant->id]);
        $before     = ['environment' => $credential->environment, 'is_active' => (bool) $credential->is_active];

        $credential->fill($request->safe()->only($changed->all()));
        $credential->environment = $request->input('environment');
        $credential->is_active   = true;
        if ($changed->isNotEmpty() || ! $credential->exists) {
            $credential->credentials_set_at = now();
        }
        $credential->save();

        // After the save, and never with the secrets themselves.
        AuditLog::record(
            'firs_credentials_updated',
            $credential,
            $before,
            ['environment' => $credential->environment, 'is_active' => true, 'fields_replaced' => $changed->all()]
        );

        return redirect()->route('settings.firs')
            ->with('success', 'NRS credentials saved and activated.');
    }

    /**
     * Deactivate (not delete) the tenant's NRS credentials.
     * Useful when migrating from sandbox to production keys.
     */
    public function deactivate(Request $request): RedirectResponse
    {
        $tenant = $request->user()->tenant;

        $credential = TenantFirsCredential::where('tenant_id', $tenant->id)->first();
        $credential?->update(['is_active' => false]);

        if ($credential) {
            AuditLog::record('firs_credentials_deactivated', $credential, ['is_active' => true], ['is_active' => false]);
        }

        return redirect()->route('settings.firs')
            ->with('success', 'NRS credentials deactivated.');
    }
}
