<?php

namespace App\Http\Controllers;

use App\Http\Requests\InvoiceRequest;
use App\Imports\InvoicesImport;
use App\Jobs\FIRS\ProcessFirsInvoiceJob;
use App\Jobs\SendInvoiceEmail;
use App\Models\Account;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\InvoiceFirsSubmission;
use App\Models\TenantFirsCredential;
use App\Repositories\InvoiceRepository;
use App\Services\InvoiceService;
use Barryvdh\DomPDF\Facade\Pdf;
use Maatwebsite\Excel\Facades\Excel;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Illuminate\Support\Facades\DB;

class InvoiceController extends Controller
{
    public function __construct(
        private readonly InvoiceService    $invoiceService,
        private readonly InvoiceRepository $invoiceRepository
    ) {}

    public function index(Request $request): View
    {
        $tenant   = $request->user()->tenant;
        $invoices = $this->invoiceRepository->paginate($tenant, $request->only([
            'status', 'customer_id', 'date_from', 'date_to', 'search',
        ]));

        $summary = $this->invoiceService->getDashboardSummary($tenant);

        return view('invoices.index', compact('invoices', 'summary'));
    }

    public function create(Request $request): View
    {
        $tenant    = $request->user()->tenant;
        $customers = Customer::where('tenant_id', $tenant->id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        return view('invoices.create', compact('customers'));
    }

    public function store(InvoiceRequest $request): RedirectResponse
    {
        $tenant = $request->user()->tenant;

        if (!$tenant->withinLimit('invoices_per_month')) {
            $limit = $tenant->plan?->limit('invoices_per_month') ?? 5;
            return back()
                ->withInput()
                ->with('error', "You have reached your plan limit of {$limit} invoices this month. Upgrade your plan to create more.");
        }

        $invoice = $this->invoiceService->create(
            $tenant,
            $request->validated(),
            $request->input('items', [])
        );

        $tenant->invalidateLimitCache('invoices_per_month');

        return redirect()->route('invoices.show', $invoice)
            ->with('success', "Invoice {$invoice->invoice_number} created successfully.");
    }

    public function preview(Request $request): JsonResponse
    {
        $tenant   = $request->user()->tenant;
        $customer = Customer::where('tenant_id', $tenant->id)
            ->find($request->input('customer_id'));

        $items = collect($request->input('items', []))->map(function ($item) use ($request) {
            $subtotal   = round(($item['quantity'] ?? 0) * ($item['unit_price'] ?? 0), 2);
            $vatAmount  = ($request->boolean('vat_applicable') && ($item['vat_applicable'] ?? true))
                ? round($subtotal * 7.5 / 100, 2) : 0;
            return (object) [
                'description'   => $item['description'] ?? '',
                'quantity'       => (float) ($item['quantity'] ?? 0),
                'unit_price'     => (float) ($item['unit_price'] ?? 0),
                'subtotal'       => $subtotal,
                'vat_applicable' => (bool) ($item['vat_applicable'] ?? true),
                'vat_amount'     => $vatAmount,
                'total'          => $subtotal + $vatAmount,
            ];
        });

        $subtotal  = $items->sum('subtotal');
        $vatAmount = $request->boolean('vat_applicable') ? $items->sum('vat_amount') : 0;
        $whtRate   = (float) ($request->input('wht_rate', 5));
        $t = \App\Support\DocumentTotals::calculate(
            (float) $subtotal,
            (float) $vatAmount,
            $request->boolean('vat_applicable'),
            $request->boolean('wht_applicable'),
            $whtRate,
            $request->input('discount_type', 'fixed'),
            (float) $request->input('discount_value', 0),
        );
        $vatAmount = $t['vat'];
        $whtAmount = $t['wht'];
        $discount  = $t['discount'];
        $total     = $t['total'];

        $invoice = (object) [
            'tenant'          => $tenant,
            'customer'        => $customer ?? (object)['name'=>'—','address'=>'','city'=>'','state'=>'','email'=>'','tin'=>''],
            'invoice_number'  => 'PREVIEW',
            'invoice_date'    => Carbon::parse($request->input('invoice_date', today())),
            'due_date'        => Carbon::parse($request->input('due_date', today()->addDays(30))),
            'reference'       => $request->input('reference'),
            'status'          => 'draft',
            'items'           => $items,
            'vat_applicable'  => $request->boolean('vat_applicable'),
            'wht_applicable'  => $request->boolean('wht_applicable'),
            'wht_rate'        => $whtRate,
            'subtotal'        => $subtotal,
            'vat_amount'      => $vatAmount,
            'wht_amount'      => $whtAmount,
            'discount_amount' => $discount,
            'discount_type'   => $request->input('discount_type', 'fixed'),
            'discount_value'  => (float) $request->input('discount_value', 0),
            'total_amount'    => $total,
            'amount_paid'     => 0,
            'balance_due'     => $total,
            'notes'           => $request->input('notes'),
            'terms'           => $request->input('terms'),
        ];

        $accent     = $tenant->accentColor();
        $accentText = $tenant->accentTextColor();

        $html = view('invoices.pdf', compact('invoice', 'accent', 'accentText'))->render();

        return response()->json(['html' => $html]);
    }

    public function show(Invoice $invoice): View
    {
        $this->authorize('view', $invoice);

        $invoice->load(['customer', 'items', 'payments', 'creator', 'tenant', 'firsSubmission']);

        $bankAccounts = Account::where('tenant_id', $invoice->tenant_id)
            ->where('type', 'asset')
            ->whereIn('sub_type', ['bank', 'cash'])
            ->where('is_active', true)
            ->orderBy('code')
            ->get(['id', 'code', 'name']);

        $userBankAccounts = \App\Models\BankAccount::withoutGlobalScope('tenant')
            ->where('tenant_id', $invoice->tenant_id)
            ->where('is_active', true)
            ->with('glAccount')
            ->orderBy('is_default', 'desc')
            ->orderBy('sort_order')
            ->get();

        return view('invoices.show', compact('invoice', 'bankAccounts', 'userBankAccounts'));
    }

    public function edit(Invoice $invoice): View|RedirectResponse
    {
        $this->authorize('update', $invoice);

        $customers = Customer::where('tenant_id', auth()->user()->tenant_id)
            ->orderBy('name')
            ->get();

        if ($invoice->isLockedByFirs()) {
            return redirect()->route('invoices.show', $invoice)->with('error', self::FIRS_LOCK_MESSAGE);
        }

        $invoice->load(['items']);

        return view('invoices.edit', compact('invoice', 'customers'));
    }

    public function update(InvoiceRequest $request, Invoice $invoice): RedirectResponse
    {
        $this->authorize('update', $invoice);

        if ($invoice->isLockedByFirs()) {
            return back()->with('error', self::FIRS_LOCK_MESSAGE);
        }

        // Prevent editing paid invoices
        if (in_array($invoice->status, ['paid', 'void'])) {
            return back()->with('error', 'Cannot edit a paid or voided invoice.');
        }

        $invoice->update($request->only([
            'customer_id', 'reference', 'invoice_date', 'due_date',
            'vat_applicable', 'wht_applicable', 'wht_rate',
            'notes', 'terms',
        ]) + [
            'discount_type'  => $request->input('discount_type') ?: 'fixed',
            'discount_value' => (float) $request->input('discount_value', 0),
        ]);

        // Rebuild line items
        $invoice->items()->delete();
        foreach ($request->input('items', []) as $index => $itemData) {
            $item = new \App\Models\InvoiceItem(array_merge($itemData, [
                'invoice_id'     => $invoice->id,
                'vat_applicable' => $invoice->vat_applicable,
                'vat_rate'       => Invoice::VAT_RATE,
                'sort_order'     => $index + 1,
            ]));
            $item->calculateTotals();
            $item->save();
        }

        $invoice->load('items');
        $invoice->recalculateTotals();

        return redirect()->route('invoices.show', $invoice)
            ->with('success', 'Invoice updated successfully.');
    }

    public function destroy(Invoice $invoice): RedirectResponse
    {
        $this->authorize('delete', $invoice);

        if ($invoice->isLockedByFirs()) {
            return back()->with('error', self::FIRS_LOCK_MESSAGE);
        }

        if ($invoice->status === 'paid') {
            return back()->with('error', 'Cannot delete a paid invoice. Void it instead.');
        }

        $invoice->delete();

        return redirect()->route('invoices.index')
            ->with('success', 'Invoice deleted.');
    }

    public function recordPayment(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->authorize('update', $invoice);

        if (is_null($invoice->customer_id)) {
            return back()->with('error', 'This is a supplier bill. Record payment from the Restock Request page instead.');
        }

        $request->validate([
            'payment_date'       => 'required|date',
            'amount'             => 'required|numeric|min:0.01|max:' . $invoice->balance_due,
            'method'             => 'required|in:cash,bank_transfer,cheque,pos,online',
            'payment_account_id' => ['required', \App\Support\TenantRule::exists('accounts')],
            'bank_account_id'    => ['nullable', \App\Support\TenantRule::exists('bank_accounts')],
            'reference'          => 'nullable|string|max:100',
        ]);

        $this->invoiceService->recordPayment($invoice, $request->only([
            'payment_date', 'amount', 'method', 'payment_account_id', 'reference', 'notes',
        ]));

        if ($request->filled('bank_account_id')) {
            $invoice->update(['bank_account_id' => $request->bank_account_id]);
        }

        return back()->with('success', 'Payment recorded and journal entry posted.');
    }

    public function printThermalReceipt(Invoice $invoice, \App\Models\InvoicePayment $payment): \Illuminate\View\View
    {
        $this->authorize('view', $invoice);

        abort_if($payment->invoice_id !== $invoice->id, 404);

        $invoice->load(['customer', 'items', 'tenant', 'payments']);

        // Balance remaining after this specific payment (ordered by id)
        $paidUpToThis = $invoice->payments
            ->where('id', '<=', $payment->id)
            ->sum('amount');
        $balanceAfterPayment = max(0, (float) $invoice->total_amount - (float) $paidUpToThis);

        $receiptNumber = 'REC-' . $invoice->invoice_number . '-' . $payment->id;

        return view('invoices.receipt-thermal', compact(
            'invoice', 'payment', 'receiptNumber', 'balanceAfterPayment'
        ));
    }

    public function downloadPdf(Invoice $invoice)
    {
        $this->authorize('view', $invoice);

        $invoice->load(['customer', 'items', 'tenant']);

        $accent     = $invoice->tenant->accentColor();
        $accentText = $invoice->tenant->accentTextColor();

        $pdf = Pdf::loadView('invoices.pdf', compact('invoice', 'accent', 'accentText'))
            ->setPaper('a4', 'portrait');

        return $pdf->download("Invoice-{$invoice->invoice_number}.pdf");
    }

    public function sendEmail(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->authorize('update', $invoice);

        // Issuing and journalling happen together: if the journal fails, the invoice stays a draft
        // rather than becoming 'sent' with no revenue or VAT in the ledger.
        // postRevenueJournal() is idempotent and skips only when the required accounts are missing.
        \Illuminate\Support\Facades\DB::transaction(function () use ($invoice) {
            if ($invoice->status === 'draft') {
                $invoice->update(['status' => 'sent']);
            }

            $invoice->load(['tenant', 'customer', 'items']);
            $this->invoiceService->postRevenueJournal($invoice);
        });

        $emailSent = false;
        if ($invoice->customer?->email) {
            SendInvoiceEmail::dispatch($invoice);
            $emailSent = true;
        }

        $message = "Invoice {$invoice->invoice_number} sent and revenue recognised in ledger.";
        if ($emailSent) {
            $message .= " A copy has been emailed to {$invoice->customer->email}.";
        } elseif ($invoice->customer && !$invoice->customer->email) {
            $message .= " No email on file for this customer — email not sent.";
        }

        return back()->with('success', $message);
    }

    public function void(Invoice $invoice): RedirectResponse
    {
        $this->authorize('update', $invoice);

        if ($invoice->isLockedByFirs()) {
            return back()->with('error', self::FIRS_LOCK_MESSAGE);
        }

        if ($invoice->amount_paid > 0) {
            return back()->with('error', 'Cannot void an invoice with recorded payments.');
        }

        $invoice->update(['status' => 'void']);

        return back()->with('success', 'Invoice voided.');
    }

    /**
     * Submit an invoice to NRS for e-Invoicing validation and signing.
     *
     * Only issued invoices (sent, partial, overdue or paid) may be submitted.
     * If a previous submission failed the job is re-queued (retry flow).
     */
    private const FIRS_LOCK_MESSAGE = 'This invoice has been sent to NRS and can no longer be changed, voided or deleted. Issue a credit note instead.';

    public function submitToFirs(Invoice $invoice): RedirectResponse
    {
        $this->authorize('update', $invoice);

        if (! $invoice->canSubmitToFirs()) {
            return back()->with('error', 'Only issued invoices (sent, part-paid, overdue or paid) can be submitted to NRS.');
        }

        if (blank($invoice->tenant->tin)) {
            return back()->with('error', 'Your company has no Tax Identification Number (TIN). Add it under Settings → Company before submitting to NRS.');
        }

        if ($invoice->firs_status === 'signed') {
            return back()->with('error', 'This invoice has already been signed by FIRS.');
        }

        // Ensure the tenant has active NRS credentials configured
        $hasCredentials = TenantFirsCredential::where('tenant_id', $invoice->tenant_id)
            ->where('is_active', true)
            ->exists();

        if (! $hasCredentials) {
            return back()->with('error', 'NRS credentials not configured. Go to Settings → NRS to set up your credentials.');
        }

        if (is_null($invoice->customer_id)) {
            return back()->with('error', 'Supplier bills cannot be submitted to NRS.');
        }

        // Claim the submission under a row lock so a double-click (or two users)
        // cannot queue the same invoice twice.
        $claimed = DB::transaction(function () use ($invoice) {
            $fresh = Invoice::withoutGlobalScope('tenant')->lockForUpdate()->find($invoice->id);

            if ($fresh->firs_status === 'signed' || $fresh->firsInProgress()) {
                return false;
            }

            // Reset a previously failed (or lost) submission so the job can retry
            $submission = InvoiceFirsSubmission::where('invoice_id', $fresh->id)->first();
            if ($submission && in_array($submission->status, ['failed', 'pending', 'validating', 'validated', 'signing'], true)) {
                $submission->update(['status' => 'pending']);
            }

            // A buyer without a TIN is a consumer: NRS wants a simplified (B2C) invoice for those.
            $fresh->update([
                'firs_status' => 'pending',
                'is_b2c'      => blank($invoice->customer?->tin),
            ]);

            return true;
        });

        if (! $claimed) {
            return back()->with('error', 'This invoice is already being submitted to NRS. Refresh in a minute to see the result.');
        }

        ProcessFirsInvoiceJob::dispatch($invoice->refresh());

        return back()->with('success', 'Invoice queued for NRS submission. Refresh this page in a minute to see the result.');
    }

    public function importForm(): View
    {
        return view('invoices.import');
    }

    public function import(Request $request): RedirectResponse
    {
        $request->validate([
            'file' => 'required|file|mimes:csv,xlsx,xls|max:2048',
        ]);

        $tenant  = $request->user()->tenant;
        $import  = new InvoicesImport($tenant, $this->invoiceService);

        Excel::import($import, $request->file('file'));

        $message = "{$import->imported} invoice(s) imported successfully.";
        if ($import->skipped > 0) {
            $message .= " {$import->skipped} row(s) skipped.";
        }

        if (!empty($import->errors)) {
            session()->flash('import_errors', $import->errors);
        }

        $type = $import->imported > 0 ? 'success' : 'error';
        return redirect()->route('invoices.import')
            ->with($type, $message);
    }

    public function downloadSample(): Response
    {
        $csv = implode("\n", [
            // Header row
            'invoice_number,customer_name,invoice_date,due_date,reference,vat_applicable,wht_applicable,wht_rate,discount_amount,notes,terms,item_description,item_quantity,item_unit_price,item_vat',
            // Invoice 1 — two line items (same invoice_number = same invoice)
            'INV-2026-0001,Acme Nigeria Ltd,2026-01-15,2026-02-14,PO-1001,yes,no,0,0,,Net 30,Web Design Services,1,500000,yes',
            'INV-2026-0001,Acme Nigeria Ltd,2026-01-15,2026-02-14,PO-1001,yes,no,0,0,,Net 30,Domain Registration (1yr),1,75000,yes',
            // Invoice 2 — single line, WHT deducted
            'INV-2026-0002,Beta Corp Ltd,2026-01-20,2026-02-19,PO-2002,yes,yes,5,0,Q1 consulting,Net 30,IT Consulting — January,10,100000,yes',
            // Invoice 3 — auto-number (leave invoice_number blank)
            ',Gamma Stores,2026-01-22,2026-02-21,,yes,no,0,5000,Discount applied,,Office Supplies,20,15000,no',
        ]);

        return response($csv, 200, [
            'Content-Type'        => 'text/csv',
            'Content-Disposition' => 'attachment; filename="invoice_import_sample.csv"',
        ]);
    }
}
