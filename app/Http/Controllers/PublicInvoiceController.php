<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use Barryvdh\DomPDF\Facade\Pdf;
use App\Models\BankAccount;
use App\Models\OnlinePayment;
use App\Services\OnlinePaymentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class PublicInvoiceController extends Controller
{
    public function __construct(private readonly OnlinePaymentService $payments) {}

    public function show(string $token): View
    {
        $invoice = Invoice::with(['tenant', 'customer', 'items', 'payments'])
            ->where('public_token', $token)
            ->whereNotIn('status', ['void', 'cancelled'])
            ->firstOrFail();

        $gateway = $this->payments->gatewayFor($invoice, auth()->user());

        // Shown so a customer always has a way to pay, with or without "Pay now".
        $bank = BankAccount::withoutGlobalScope('tenant')
            ->where('tenant_id', $invoice->tenant_id)
            ->where('is_active', true)
            ->whereNotNull('account_number')
            ->orderByRaw('CASE WHEN id = ? THEN 0 ELSE 1 END', [$invoice->bank_account_id ?? 0])
            ->orderByDesc('is_default')->orderBy('sort_order')->orderBy('id')
            ->first();

        return view('invoices.public', compact('invoice', 'gateway', 'bank'));
    }

    public function pay(Request $request, string $token): RedirectResponse
    {
        $invoice = $this->findInvoice($token);
        $back    = redirect()->route('invoice.public.show', $token);
        $gateway = $this->payments->gatewayFor($invoice, auth()->user());

        if (!$gateway) {
            return $back->with('error', 'This invoice cannot be paid online.');
        }

        $email = $invoice->customer?->email;

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $email = $request->validate(['email' => 'required|email|max:255'])['email'];
        }

        $url = $this->payments->start($invoice, $gateway, $email);

        return $url
            ? redirect()->away($url)
            : $back->with('error', 'We could not start the payment. Please try again, or pay by bank transfer.');
    }

    /** Where the provider sends the customer back. The query string only says which payment to check. */
    public function payCallback(Request $request, string $token): RedirectResponse
    {
        $invoice = $this->findInvoice($token);

        $payment = OnlinePayment::withoutGlobalScope('tenant')
            ->where('invoice_id', $invoice->id)
            ->where('reference', (string) $request->query('reference'))
            ->firstOrFail();

        try {
            $payment = $this->payments->settle($payment);
        } catch (\Throwable $e) {
            report($e); // the webhook or the scheduled re-check will try again
        }

        [$type, $message] = match ($payment->status) {
            OnlinePayment::PAID            => ['success', 'Payment received. Thank you.'],
            OnlinePayment::TEST_SUCCESSFUL => ['success', 'Test payment succeeded. No money moved and the invoice was not changed.'],
            OnlinePayment::REVIEW          => ['success', "Payment received. {$invoice->tenant->name} will confirm how it has been applied."],
            OnlinePayment::FAILED          => ['error', 'The payment did not go through. You can try again.'],
            default                        => ['success', 'Your payment is being confirmed. Please do not pay again; refresh this page in a few minutes.'],
        };

        return redirect()->route('invoice.public.show', $token)->with($type, $message);
    }

    private function findInvoice(string $token): Invoice
    {
        return Invoice::withoutGlobalScope('tenant')
            ->with(['tenant', 'customer' => fn ($query) => $query->withoutGlobalScope('tenant')])
            ->where('public_token', $token)
            ->whereNotIn('status', ['void', 'cancelled'])
            ->firstOrFail();
    }

    public function downloadPdf(string $token): Response
    {
        $invoice = Invoice::with(['tenant', 'customer', 'items', 'payments'])
            ->where('public_token', $token)
            ->whereNotIn('status', ['void', 'cancelled'])
            ->firstOrFail();

        $accent     = $invoice->tenant->accentColor();
        $accentText = $invoice->tenant->accentTextColor();

        $pdf = Pdf::loadView('invoices.pdf', compact('invoice', 'accent', 'accentText'))
            ->setPaper('a4', 'portrait');

        return $pdf->download("Invoice-{$invoice->invoice_number}.pdf");
    }
}
