<?php

namespace App\Jobs\FIRS;

use App\Events\FIRS\InvoiceStatusUpdated;
use App\Models\Invoice;
use App\Models\InvoiceFirsSubmission;
use App\Models\TenantFirsCredential;
use App\Services\FIRS\FirsApiClient;
use App\Services\FIRS\IrnService;
use App\Services\FIRS\UblPayloadBuilder;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use RuntimeException;
use Throwable;

/**
 * Drives the full NRS e-Invoicing pipeline for a single invoice.
 *
 * State machine on invoice.firs_status:
 *   pending → validating → signing → signed
 *                        ↘ failed (any step)
 *
 * The job is idempotent: if the invoice already has a submission record with
 * a terminal status (signed/failed), the job exits immediately.
 */
class ProcessFirsInvoiceJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries   = 3;
    public int $timeout = 120;

    /** Seconds to wait before the second and third attempts. */
    public function backoff(): array
    {
        return [60, 300];
    }

    public function __construct(
        public readonly Invoice $invoice
    ) {}

    public function handle(
        IrnService       $irnService,
        UblPayloadBuilder $ublBuilder,
    ): void {
        $invoice = $this->invoice->fresh(['tenant', 'customer', 'items']);

        try {
            $credential = TenantFirsCredential::forTenant($invoice->tenant_id);
        } catch (RuntimeException $e) {
            $this->failPermanently($e); // retrying will not create credentials

            return;
        }

        $client = new FirsApiClient($credential);

        // ── Get or create submission record ───────────────────────────────────
        $submission = InvoiceFirsSubmission::firstOrCreate(
            ['invoice_id' => $invoice->id],
            ['tenant_id'  => $invoice->tenant_id, 'status' => 'pending'],
        );

        // Skip if already in a terminal state
        if (in_array($submission->status, ['signed', 'failed'], true)) {
            return;
        }

        $submission->restartIfInterrupted();
        $submission->incrementAttempts();

        try {
            // ── Step 1: Generate / reuse IRN ──────────────────────────────────
            $irn = $submission->irn ?? $irnService->generate($invoice);
            if (! $submission->irn) {
                $submission->update(['irn' => $irn]);
            }

            // ── Step 2: Build UBL payload ─────────────────────────────────────
            $payload = $ublBuilder->build($invoice, $irn);

            // ── Step 3: Validate ──────────────────────────────────────────────
            $this->transitionInvoice($invoice, 'validating');
            $submission->transitionTo('validating');

            $client->validateInvoice($payload);

            $submission->transitionTo('validated');

            // ── Step 4: Sign ──────────────────────────────────────────────────
            $this->transitionInvoice($invoice, 'signing');
            $submission->transitionTo('signing');

            $signResponse = $client->signInvoice($payload);
        } catch (\DomainException $e) {
            $this->failPermanently($e); // a data problem on our side

            return;
        } catch (RuntimeException $e) {
            // NRS refused the invoice (4xx other than "slow down"): sending it again changes nothing.
            if ($this->isRejection($e)) {
                $this->failPermanently($e);

                return;
            }

            throw $e;
        }

        // ── Step 5: Persist FIRS-issued values ────────────────────────────────
        $submission->update([
            'status'        => 'signed',
            'csid'          => $signResponse['csid']   ?? null,
            'qr_code_data'  => $signResponse['qrCode'] ?? null,
            'firs_response' => $signResponse,
        ]);

        $previousStatus = $invoice->firs_status;
        $invoice->update(['firs_status' => 'signed']);

        InvoiceStatusUpdated::dispatch($invoice->fresh(), $previousStatus);
    }

    /**
     * Called by Laravel when all retries are exhausted.
     * Marks both the invoice and submission as failed.
     */
    public function failed(Throwable $exception): void
    {
        $invoice    = $this->invoice->fresh();
        $submission = InvoiceFirsSubmission::where('invoice_id', $invoice->id)->first();

        if ($submission && ! in_array($submission->status, ['signed'], true)) {
            // The reason is kept so a person can see why, without digging through logs.
            $submission->update([
                'status'        => 'failed',
                'firs_response' => ['error' => $exception->getMessage()],
            ]);
        }

        $previousStatus = $invoice->firs_status;

        if ($invoice->firs_status !== 'signed') {
            $invoice->update(['firs_status' => 'failed']);
            InvoiceStatusUpdated::dispatch($invoice->fresh(), $previousStatus);
        }
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    /** NRS answered with a client error that retrying cannot fix (timeouts and rate limits excepted). */
    private function isRejection(RuntimeException $e): bool
    {
        $status = $e->getCode();

        return $status >= 400 && $status < 500 && ! in_array($status, [408, 429], true);
    }

    /** Stop now and mark the invoice failed, without using the remaining attempts. */
    private function failPermanently(Throwable $e): void
    {
        $this->job ? $this->fail($e) : $this->failed($e);
    }

    /**
     * Update invoice.firs_status with a forward-only guard.
     */
    private function transitionInvoice(Invoice $invoice, string $newStatus): void
    {
        $order   = ['draft', 'pending', 'validating', 'signing', 'signed', 'failed'];
        $current = array_search($invoice->firs_status, $order, true);
        $target  = array_search($newStatus, $order, true);

        if ($target !== false && $target > $current) {
            $invoice->update(['firs_status' => $newStatus]);
        }
    }
}
