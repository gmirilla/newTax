<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SubscriptionEvent extends Model
{
    public const TRIAL_STARTED = 'trial_started';
    public const TRIAL_ENDED   = 'trial_ended';   // trial finished on the Free plan
    public const CANCELLED     = 'cancelled';
    public const SUSPENDED     = 'suspended';     // renewal payment failed
    public const DOWNGRADED    = 'downgraded';    // paid plan to Free

    public $timestamps = false;

    protected $fillable = [
        'tenant_id', 'event', 'from_status', 'to_status', 'from_plan_id', 'to_plan_id', 'occurred_at',
    ];

    protected $casts = ['occurred_at' => 'datetime'];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
