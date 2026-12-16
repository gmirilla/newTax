<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class AuditLog extends Model
{
    protected $fillable = [
        'tenant_id', 'user_id', 'acting_on_behalf_of_user_id', 'event', 'auditable_type', 'auditable_id',
        'old_values', 'new_values', 'ip_address', 'user_agent', 'url', 'tags',
    ];

    protected $casts = [
        'old_values' => 'array',
        'new_values' => 'array',
    ];

    public $timestamps = true;
    const UPDATED_AT = null; // Audit logs are immutable

    protected static function booted(): void
    {
        // A partner-firm user impersonates a shared proxy account inside the
        // client tenant (see FirmClientLinkService::enterClientWorkspace()),
        // so user_id alone can't identify which real firm employee acted.
        static::creating(function (AuditLog $log) {
            if ($log->acting_on_behalf_of_user_id === null && session()->has('partner_origin_user_id')) {
                $log->acting_on_behalf_of_user_id = session('partner_origin_user_id');
            }
        });
    }

    public function actingOnBehalfOfUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acting_on_behalf_of_user_id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function auditable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Record an audit event. Called from AuditLogMiddleware or services.
     */
    public static function record(
        string $event,
        Model $model,
        array $oldValues = [],
        array $newValues = [],
        string $tags = '',
        ?int $tenantId = null,
        ?int $userId = null
    ): void {
        self::create([
            'tenant_id'      => $tenantId ?? auth()->user()?->tenant_id,
            'user_id'        => $userId ?? auth()->id(),
            'event'          => $event,
            'auditable_type' => get_class($model),
            'auditable_id'   => $model->getKey(),
            'old_values'     => $oldValues,
            'new_values'     => $newValues,
            'ip_address'     => request()->ip(),
            'user_agent'     => request()->userAgent(),
            'url'            => request()->fullUrl(),
            'tags'           => $tags,
        ]);
    }
}
