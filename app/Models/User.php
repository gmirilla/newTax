<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class User extends Authenticatable implements MustVerifyEmail
{
    use HasApiTokens {
        createToken as protected issueApiToken;
    }
    use HasFactory, Notifiable;

    /** The account that unattended online payments are recorded under. */
    public const SYSTEM_ONLINE_PAYMENTS_EMAIL = 'online-payments@system.invalid';

    protected $fillable = [
        'tenant_id', 'name', 'email', 'password',
        'role', 'is_active', 'is_superadmin', 'phone', 'module_access',
        'is_partner_proxy', 'email_verified_at',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password'          => 'hashed',
            'is_active'         => 'boolean',
            'is_superadmin'     => 'boolean',
            'tenant_id'         => 'integer',
            'module_access'     => 'array',
            'is_partner_proxy'  => 'boolean',
            'is_system'         => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(function (self $user) {
            if ($user->is_system) {
                throw new \LogicException('System users cannot be deleted.');
            }
        });

        static::updating(function (self $user) {
            if ($user->getOriginal('is_system')
                && $user->isDirty(['email', 'password', 'role', 'tenant_id', 'is_active', 'is_superadmin', 'is_system'])) {
                throw new \LogicException('System users cannot be changed.');
            }
        });
    }

    public static function systemOnlinePayments(): self
    {
        return static::where('is_system', true)
            ->where('email', self::SYSTEM_ONLINE_PAYMENTS_EMAIL)
            ->firstOrFail();
    }

    /** An empty hash never matches, so a system user can never sign in with a password. */
    public function getAuthPassword()
    {
        return $this->is_system ? '' : parent::getAuthPassword();
    }

    public function createToken(string $name, array $abilities = ['*'], ?\DateTimeInterface $expiresAt = null)
    {
        if ($this->is_system) {
            throw new \LogicException('System users cannot hold API tokens.');
        }

        return $this->issueApiToken($name, $abilities, $expiresAt);
    }

    public const ROLE_ADMIN       = 'admin';
    public const ROLE_ACCOUNTANT  = 'accountant';
    public const ROLE_STAFF       = 'staff';

    public const MODULE_LIST = [
        'invoices'          => 'Invoices & Quotes',
        'expenses'          => 'Expenses',
        'inventory'         => 'Inventory',
        'inventory_reports' => 'Inventory Reports',
        'manufacturing'     => 'Manufacturing',
        'maintenance'       => 'Maintenance',
        'storefront'        => 'Online Storefront',
        'payroll'           => 'Payroll',
        'reports'           => 'Reports',
        'advanced_reports'  => 'Advanced Reports (Ledger, Balance Sheet, Trial Balance)',
        'api_access'        => 'API Access',
        'bank_accounts'     => 'Bank Accounts',
        'chart_of_accounts' => 'Chart of Accounts',
    ];

    public static function moduleDefaults(string $role): array
    {
        $on  = array_fill_keys(array_keys(self::MODULE_LIST), true);
        $off = array_fill_keys(array_keys(self::MODULE_LIST), false);

        return match($role) {
            self::ROLE_ADMIN, self::ROLE_ACCOUNTANT => $on,
            default => $off,
        };
    }

    public function canAccess(string $module): bool
    {
        if ($this->isAdmin()) {
            return true;
        }

        $access = $this->module_access;

        if ($access === null) {
            return self::moduleDefaults($this->role)[$module] ?? false;
        }

        return (bool) ($access[$module] ?? self::moduleDefaults($this->role)[$module] ?? false);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function isSuperAdmin(): bool
    {
        return (bool) $this->is_superadmin;
    }

    public function isAdmin(): bool
    {
        return $this->role === self::ROLE_ADMIN;
    }

    public function isAccountant(): bool
    {
        return in_array($this->role, [self::ROLE_ADMIN, self::ROLE_ACCOUNTANT]);
    }

    public function hasRole(string $role): bool
    {
        return $this->role === $role;
    }

    public function sendPasswordResetNotification($token): void
    {
        if ($this->is_system) {
            return;
        }

        $this->notify(new \App\Notifications\ResetPasswordNotification($token));
    }
}
