<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvoiceFirsSubmission extends Model
{
    protected $table = 'invoice_firs_submissions';

    protected $fillable = [
        'invoice_id',
        'tenant_id',
        'irn',
        'csid',
        'qr_code_data',
        'status',
        'firs_response',
        'attempts',
        'last_attempted_at',
    ];

    protected $casts = [
        'firs_response'    => 'array',
        'attempts'         => 'integer',
        'last_attempted_at' => 'datetime',
    ];

    /**
     * Valid forward-only status transitions.
     * A status may only move to a value that appears after it in this map.
     */
    public const TRANSITIONS = [
        'pending'    => ['validating', 'failed'],
        'validating' => ['validated', 'failed'],
        'validated'  => ['signing', 'failed'],
        'signing'    => ['signed', 'failed'],
        'signed'     => [],
        'failed'     => ['pending'], // allow retry from failed
    ];

    // ── Relationships ─────────────────────────────────────────────────────────

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    /**
     * Human-readable reason for a failed submission, or null.
     */
    public function failureReason(): ?string
    {
        if ($this->status !== 'failed') {
            return null;
        }

        $r = $this->firs_response;
        $msg = is_array($r) ? ($r['error'] ?? $r['message'] ?? null) : null;

        return is_string($msg) && $msg !== '' ? $msg : 'NRS did not accept this invoice. Please try again.';
    }

    /**
     * An <img>-ready data URI for the QR code, or null when none was returned.
     * If NRS sent a ready-made image it is used as is; otherwise the returned
     * text is encoded into a QR code (SVG).
     */
    public function qrImageSrc(): ?string
    {
        $data = trim((string) $this->qr_code_data);
        if ($data === '') {
            return null;
        }

        if (preg_match('#^data:image/(png|jpeg|gif|svg\+xml);base64,[A-Za-z0-9+/=]+$#', $data)) {
            return $data;
        }

        try {
            $svg = (new \BaconQrCode\Writer(new \BaconQrCode\Renderer\ImageRenderer(
                new \BaconQrCode\Renderer\RendererStyle\RendererStyle(200, 1),
                new \BaconQrCode\Renderer\Image\SvgImageBackEnd()
            )))->writeString($data);
        } catch (\Throwable) {
            return null;
        }

        return 'data:image/svg+xml;base64,' . base64_encode($svg);
    }

    public function canTransitionTo(string $newStatus): bool
    {
        return in_array($newStatus, self::TRANSITIONS[$this->status] ?? [], true);
    }

    public function transitionTo(string $newStatus): void
    {
        if (! $this->canTransitionTo($newStatus)) {
            throw new \RuntimeException(
                "Invalid NRS submission status transition: {$this->status} → {$newStatus}"
            );
        }

        $this->update([
            'status'           => $newStatus,
            'last_attempted_at' => now(),
        ]);
    }

    /**
     * A new attempt after one that stopped part-way (a timeout, an NRS outage)
     * starts the pipeline again. Finished submissions are left alone.
     */
    public function restartIfInterrupted(): void
    {
        if (in_array($this->status, ['validating', 'validated', 'signing'], true)) {
            $this->update(['status' => 'pending']);
        }
    }

    public function incrementAttempts(): void
    {
        $this->increment('attempts');
        $this->update(['last_attempted_at' => now()]);
    }
}
