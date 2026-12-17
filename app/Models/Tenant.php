<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;
use App\Models\SubscriptionPayment;

class Tenant extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name', 'slug', 'email', 'phone', 'address', 'city', 'state',
        'tin', 'rc_number', 'business_type', 'tax_category',
        'annual_turnover', 'vat_registered', 'vat_number', 'logo',
        'currency', 'subscription_plan', 'subscription_expires_at', 'is_active',
        'is_professional_firm',
        'plan_id', 'next_plan_id', 'subscription_status', 'billing_cycle', 'trial_ends_at', 'limit_window_start',
        'paystack_customer_id', 'paystack_subscription_code',
        'referral_code', 'partner_code', 'referred_by_code', 'referral_credit_ngn',
        'acquisition_source', 'utm_source', 'utm_medium', 'utm_campaign',
        'invoice_accent_color', 'show_name_with_logo',
    ];

    protected $casts = [
        'annual_turnover'        => 'decimal:2',
        'vat_registered'         => 'boolean',
        'is_active'              => 'boolean',
        'is_professional_firm'   => 'boolean',
        'show_name_with_logo'    => 'boolean',
        'subscription_expires_at' => 'datetime',
        'trial_ends_at'           => 'datetime',
        'limit_window_start'      => 'datetime',
        'referral_credit_ngn'     => 'decimal:2',
    ];

    // Nigerian tax thresholds — 2026 (Finance Act 2025)
    // ₦50M — held here pending confirmation of the gazetted figure (sources disagree between ₦50M and ₦100M).
    // Does not yet model the ₦250M fixed-asset test or the professional-services exclusion.
    public const VAT_THRESHOLD  = 50_000_000;
    public const CIT_SMALL_MAX  = 50_000_000;  // ₦50M — 0% CIT (2026 threshold)
    public const CIT_SMALL_RATE = 0;
    public const CIT_LARGE_RATE = 30;          // >₦50M — 30% CIT

    // --- Relationships ---

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function nextPlan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'next_plan_id');
    }

    public function subscriptionPayments(): HasMany
    {
        return $this->hasMany(SubscriptionPayment::class);
    }

    public function enterpriseAgreements(): HasMany
    {
        return $this->hasMany(EnterpriseAgreement::class);
    }

    public function referralsMade(): HasMany
    {
        return $this->hasMany(Referral::class, 'referrer_tenant_id');
    }

    public function referralCreditLedger(): HasMany
    {
        return $this->hasMany(ReferralCreditLedger::class);
    }

    public function generateReferralCode(): string
    {
        do {
            $code = strtoupper(Str::random(8));
        } while (static::where('referral_code', $code)->exists());

        $this->update(['referral_code' => $code]);

        return $code;
    }

    public function referralLink(): string
    {
        $code = $this->referral_code ?? $this->generateReferralCode();

        return route('register') . '?ref=' . $code;
    }

    public function accentColor(): string
    {
        return $this->invoice_accent_color ?? '#008751';
    }

    public function accentTextColor(): string
    {
        $hex = ltrim($this->accentColor(), '#');
        $r   = hexdec(substr($hex, 0, 2));
        $g   = hexdec(substr($hex, 2, 2));
        $b   = hexdec(substr($hex, 4, 2));
        $luminance = (0.299 * $r + 0.587 * $g + 0.114 * $b) / 255;

        return $luminance > 0.5 ? '#111827' : '#ffffff';
    }

    public function platformInvoices(): HasMany
    {
        return $this->hasMany(PlatformInvoice::class);
    }

    public function hasPendingPlanChange(): bool
    {
        return $this->next_plan_id !== null;
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function accounts(): HasMany
    {
        return $this->hasMany(Account::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }

    /** Clients this tenant manages as an accounting firm. */
    public function firmLinksAsFirm(): HasMany
    {
        return $this->hasMany(FirmClientLink::class, 'firm_tenant_id');
    }

    /** Accounting firms managing this tenant. */
    public function firmLinksAsClient(): HasMany
    {
        return $this->hasMany(FirmClientLink::class, 'client_tenant_id');
    }

    public function vendors(): HasMany
    {
        return $this->hasMany(Vendor::class);
    }

    public function storefront(): HasOne
    {
        return $this->hasOne(Storefront::class);
    }

    public function storefrontProducts(): HasMany
    {
        return $this->hasMany(StorefrontProduct::class);
    }

    public function storefrontOrders(): HasMany
    {
        return $this->hasMany(StorefrontOrder::class);
    }

    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class);
    }

    public function vatReturns(): HasMany
    {
        return $this->hasMany(VatReturn::class);
    }

    public function whtRecords(): HasMany
    {
        return $this->hasMany(WhtRecord::class);
    }

    public function citRecords(): HasMany
    {
        return $this->hasMany(CitRecord::class);
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class);
    }

    public function inventoryCategories(): HasMany
    {
        return $this->hasMany(InventoryCategory::class);
    }

    public function inventoryItems(): HasMany
    {
        return $this->hasMany(InventoryItem::class);
    }

    public function salesOrders(): HasMany
    {
        return $this->hasMany(SalesOrder::class);
    }

    public function restockRequests(): HasMany
    {
        return $this->hasMany(RestockRequest::class);
    }

    public function inventoryAlerts(): HasMany
    {
        return $this->hasMany(InventoryAlert::class);
    }

    // --- Tax helper methods ---

    public function getCitRate(): float
    {
        return match ($this->tax_category) {
            'small'  => self::CIT_SMALL_RATE,
            'large'  => self::CIT_LARGE_RATE,
            'medium' => self::CIT_LARGE_RATE, // legacy — treated as large under 2026 rules
            default  => self::CIT_SMALL_RATE,
        };
    }

    public function isVatRegistered(): bool
    {
        return $this->vat_registered || $this->annual_turnover >= self::VAT_THRESHOLD;
    }

    public function updateTaxCategory(): void
    {
        $turnover = $this->annual_turnover;

        // 2026: professional firms are always 'large' regardless of turnover
        if ($this->is_professional_firm) {
            $this->tax_category = 'large';
        } else {
            $this->tax_category = $turnover <= self::CIT_SMALL_MAX ? 'small' : 'large';
        }

        if ($this->annual_turnover >= self::VAT_THRESHOLD) {
            $this->vat_registered = true;
        }

        $this->save();
    }

    // --- Subscription helpers ---

    public function isOnTrial(): bool
    {
        return $this->subscription_status === 'trialing'
            && $this->trial_ends_at
            && $this->trial_ends_at->isFuture();
    }

    public function trialExpired(): bool
    {
        return $this->subscription_status === 'trialing'
            && $this->trial_ends_at
            && $this->trial_ends_at->isPast();
    }

    public function isInGracePeriod(): bool
    {
        if ($this->isOnTrial()) return false;
        if (!in_array($this->subscription_status, ['active', 'cancelled', 'suspended'])) return false;
        if (!$this->subscription_expires_at) return false;

        return $this->subscription_expires_at->isPast()
            && $this->subscription_expires_at->copy()->addDays(7)->isFuture();
    }

    public function graceDaysLeft(): int
    {
        if (!$this->isInGracePeriod()) return 0;
        return max(0, (int) now()->diffInDays($this->subscription_expires_at->copy()->addDays(7)));
    }

    public function subscriptionActive(): bool
    {
        if ($this->isOnTrial()) return true;

        // cancelled = won't renew but access continues until expiry
        // suspended = payment failed; grace period: 7 days after expiry before enforcement kicks in
        if (in_array($this->subscription_status, ['active', 'cancelled', 'suspended'])) {
            if (!$this->subscription_expires_at) return true; // perpetual
            return $this->subscription_expires_at->copy()->addDays(7)->isFuture();
        }

        return false;
    }

    /** Check a feature flag against the current plan; denies when subscription is inactive. */
    public function planAllows(string $feature): bool
    {
        if (!$this->plan) return false;
        if (!$this->subscriptionActive()) return false;
        return $this->plan->allows($feature);
    }

    /** Check a numeric limit (null = unlimited). Falls back to Free defaults when subscription is inactive. */
    public function withinLimit(string $resource): bool
    {
        if (!$this->plan) return false;

        $limit = $this->subscriptionActive()
            ? $this->plan->limit($resource)
            : (int) (Plan::LIMIT_DEFAULTS[$resource] ?? 0);

        if ($limit === null) return true;
        if ($limit <= 0)     return false;

        // Cache counts for 5 minutes to avoid a DB query on every request
        $month    = now()->format('Y-m');
        $cacheKey = "tenant.{$this->id}.limit.{$resource}.{$month}";
        $current  = \Illuminate\Support\Facades\Cache::remember($cacheKey, 300, fn() => match ($resource) {
            'invoices_per_month' => $this->invoices()
                ->where('created_at', '>=', $this->monthlyLimitWindowStart())
                ->count(),
            'quotes_per_month' => \App\Models\Quote::where('tenant_id', $this->id)
                ->where('created_at', '>=', $this->monthlyLimitWindowStart())
                ->count(),
            'users'         => $this->users()->where('is_partner_proxy', false)->count(),
            'payroll_staff' => \App\Models\Employee::where('tenant_id', $this->id)->where('is_active', true)->count(),
            'customers'     => $this->customers()->count(),
            default         => 0,
        });

        return $current < $limit;
    }

    /**
     * Start of the window used for per-month limits: the 1st of the current month,
     * or later if the trial ended this month (so trial-plan usage isn't counted
     * against the Free quota). Resets automatically each month.
     */
    public function monthlyLimitWindowStart(): \Carbon\Carbon
    {
        $start = now()->startOfMonth();

        // Trial has lapsed but the downgrade job hasn't run yet
        $trialEnd = $this->trialExpired() ? $this->trial_ends_at : $this->limit_window_start;

        return ($trialEnd && $trialEnd->greaterThan($start)) ? $trialEnd->copy() : $start;
    }

    /** Invalidate withinLimit cache for a resource after a record is created. */
    public function invalidateLimitCache(string $resource): void
    {
        \Illuminate\Support\Facades\Cache::forget("tenant.{$this->id}.limit.{$resource}." . now()->format('Y-m'));
    }

    /** Assign a plan and sync the legacy subscription_plan slug. */
    public function assignPlan(Plan $plan, ?string $status = 'active', ?\Carbon\Carbon $expiresAt = null, ?\Carbon\Carbon $trialEndsAt = null): void
    {
        // Leaving a trial: restart the monthly usage window and drop stale cached counts
        $leavingTrial = $this->subscription_status === 'trialing' && $status !== 'trialing';

        $this->update([
            'limit_window_start'      => $leavingTrial ? ($this->trial_ends_at?->isPast() ? $this->trial_ends_at : now()) : $this->limit_window_start,
            'plan_id'                 => $plan->id,
            'subscription_plan'       => $plan->slug,
            'subscription_status'     => $status,
            'subscription_expires_at' => $expiresAt,
            'trial_ends_at'           => $trialEndsAt,
        ]);

        if ($leavingTrial) {
            $this->invalidateLimitCache('invoices_per_month');
            $this->invalidateLimitCache('quotes_per_month');
        }
    }
}
