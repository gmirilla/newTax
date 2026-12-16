<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\OnlinePayment;
use App\Models\TenantPaymentGateway;
use App\Services\Gateways\GatewayRegistry;
use App\Services\TenantGatewayService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TenantPaymentGatewayController extends Controller
{
    public function __construct(
        private readonly GatewayRegistry $registry,
        private readonly TenantGatewayService $gateways,
    ) {}

    public function index(Request $request): View
    {
        return view('settings.payments', [
            'drivers'    => $this->registry->all(),
            'comingSoon' => GatewayRegistry::COMING_SOON,
            'gateways'   => TenantPaymentGateway::with('account')
                ->where('tenant_id', $request->user()->tenant_id)
                ->orderBy('provider')->orderBy('mode')
                ->get(),
            'readOnly'   => (bool) session('superadmin_id'),
            'payments'   => OnlinePayment::with('invoice')
                ->where('tenant_id', $request->user()->tenant_id)
                ->whereIn('status', [OnlinePayment::PAID, OnlinePayment::REVIEW, OnlinePayment::TEST_SUCCESSFUL])
                ->latest('paid_at')->limit(20)->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->denyImpersonation();

        $chosen = $request->validate([
            'provider' => ['required', Rule::in(array_keys($this->registry->all()))],
            'mode'     => ['required', Rule::in([TenantPaymentGateway::MODE_TEST, TenantPaymentGateway::MODE_LIVE])],
        ]);

        $driver = $this->registry->get($chosen['provider']);

        $data = $request->validate(
            $driver->rules($chosen['mode']) + ['current_password' => ['required', 'current_password']],
            ['regex' => "The :attribute does not look like a {$chosen['mode']} key."]
        );

        unset($data['current_password']);

        $this->gateways->saveKeys(
            $request->user()->tenant, $request->user(), $chosen['provider'], $chosen['mode'], $data
        );

        return back()->with('success', 'Keys saved. Test the connection, then activate the gateway.');
    }

    public function test(TenantPaymentGateway $gateway): RedirectResponse
    {
        $this->authorizeChange($gateway);

        return $this->gateways->testConnection($gateway)
            ? back()->with('success', 'Connection successful.')
            : back()->with('error', 'The provider did not accept these keys, or could not be reached. Check them and try again.');
    }

    public function activate(Request $request, TenantPaymentGateway $gateway): RedirectResponse
    {
        $this->authorizeChange($gateway);
        $this->confirmPassword($request);

        try {
            $this->gateways->activate($gateway, $request->user());
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Gateway activated.');
    }

    public function deactivate(Request $request, TenantPaymentGateway $gateway): RedirectResponse
    {
        $this->authorizeChange($gateway);
        $this->confirmPassword($request);

        $this->gateways->deactivate($gateway, $request->user());

        return back()->with('success', 'Gateway deactivated.');
    }

    public function destroy(Request $request, TenantPaymentGateway $gateway): RedirectResponse
    {
        $this->authorizeChange($gateway);
        $this->confirmPassword($request);

        try {
            $this->gateways->remove($gateway, $request->user());
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Gateway keys removed.');
    }

    /** An admin confirms they have refunded or recorded a payment that could not be applied. */
    public function resolve(Request $request, OnlinePayment $payment): RedirectResponse
    {
        $this->denyImpersonation();
        abort_unless($payment->tenant_id == $request->user()->tenant_id, 404);
        abort_unless($payment->status === OnlinePayment::REVIEW, 422);

        $payment->update(['resolved_at' => now(), 'resolved_by_user_id' => $request->user()->id]);
        AuditLog::record('online_payment_resolved', $payment, [], ['reference' => $payment->reference], 'payments');

        return back()->with('success', 'Marked as dealt with.');
    }

    private function authorizeChange(TenantPaymentGateway $gateway): void
    {
        $this->denyImpersonation();

        abort_unless($gateway->tenant_id == auth()->user()->tenant_id, 404);
    }

    /** Support staff signed in as a company may look, but never touch its keys. */
    private function denyImpersonation(): void
    {
        abort_if(session()->has('superadmin_id'), 403, 'Payment keys cannot be changed while impersonating.');
    }

    private function confirmPassword(Request $request): void
    {
        $request->validate(['current_password' => ['required', 'current_password']]);
    }
}
