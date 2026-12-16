<?php

namespace App\Http\Controllers;

use App\Models\GatewayPayout;
use App\Models\Tenant;
use App\Services\GatewayAccountingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class GatewayPayoutController extends Controller
{
    public function __construct(private readonly GatewayAccountingService $accounting) {}

    public function index(Request $request): View|RedirectResponse
    {
        $tenant = $request->user()->tenant;

        if ($redirect = $this->denyWithoutPlan($tenant)) {
            return $redirect;
        }

        return view('payouts.index', [
            'payments'     => $this->accounting->awaitingPayout($tenant)->with('invoice')->orderBy('paid_at')->get(),
            'bankAccounts' => $this->accounting->bankAccounts($tenant),
            'payouts'      => GatewayPayout::with('bankAccount')->withCount('payments')
                ->where('tenant_id', $tenant->id)
                ->latest('payout_date')->latest('id')->limit(50)->get(),
            'readOnly'     => (bool) session('superadmin_id'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->denyImpersonation();

        $tenant = $request->user()->tenant;

        if ($redirect = $this->denyWithoutPlan($tenant)) {
            return $redirect;
        }

        $data = $request->validate([
            'payments'        => ['required', 'array', 'max:500'],
            'payments.*'      => ['integer'],
            'bank_account_id' => ['required', 'integer'],
            'payout_date'     => ['required', 'date', 'before_or_equal:today'],
            'amount'          => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
            'note'            => ['nullable', 'string', 'max:255'],
        ], ['payments.required' => 'Tick the payments that make up this transfer.']);

        try {
            $this->accounting->recordPayout(
                $tenant, $request->user(), $data['payments'], (int) $data['bank_account_id'],
                $data['payout_date'], (string) $data['amount'], $data['note'] ?? null,
            );
        } catch (\DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Payout recorded.');
    }

    /** Not plan-checked: a mistake must always be correctable. */
    public function destroy(Request $request, GatewayPayout $payout): RedirectResponse
    {
        $this->denyImpersonation();
        abort_unless($payout->tenant_id == $request->user()->tenant_id, 404);

        try {
            $this->accounting->voidPayout($payout, $request->user());
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Payout undone.');
    }

    /**
     * The plan middleware also checks per-user module access, which would shut
     * accountants out, so the plan is checked here. A company that has downgraded
     * can still record the money it already collected.
     */
    private function denyWithoutPlan(Tenant $tenant): ?RedirectResponse
    {
        if ($tenant->planAllows('online_payments') || session()->has('superadmin_id')
            || $this->accounting->awaitingPayout($tenant)->exists()
            || GatewayPayout::where('tenant_id', $tenant->id)->exists()) {
            return null;
        }

        return redirect()->route('billing')
            ->with('upgrade_feature', 'online_payments')
            ->with('error', 'This feature requires a higher plan.');
    }

    private function denyImpersonation(): void
    {
        abort_if(session()->has('superadmin_id'), 403, 'Payouts cannot be changed while impersonating.');
    }
}
