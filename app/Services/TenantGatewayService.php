<?php

namespace App\Services;

use App\Mail\PaymentGatewayChanged;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\OnlinePayment;
use App\Models\Tenant;
use App\Models\TenantPaymentGateway;
use App\Models\User;
use App\Services\Gateways\GatewayRegistry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class TenantGatewayService
{
    private const CLEARING_ACCOUNT_NAME = 'Online Payment Clearing';

    public function __construct(private readonly GatewayRegistry $registry) {}

    /** Store new keys. They must pass a connection test again before going live. */
    public function saveKeys(Tenant $tenant, User $actor, string $provider, string $mode, array $credentials): TenantPaymentGateway
    {
        $driver = $this->registry->get($provider);

        $gateway = DB::transaction(function () use ($tenant, $actor, $driver, $mode, $credentials) {
            $gateway = TenantPaymentGateway::firstOrNew([
                'tenant_id' => $tenant->id,
                'provider'  => $driver->key(),
                'mode'      => $mode,
            ]);

            $gateway->fill([
                'credentials'        => $credentials,
                'secret_last4'       => substr($credentials[$driver->secretField()], -4),
                'account_id'         => $gateway->account_id ?? $this->clearingAccount($tenant)->id,
                'is_active'          => false,
                'verified_at'        => null,
                'webhook_token'      => $gateway->webhook_token ?? Str::random(48),
                'updated_by_user_id' => $actor->id,
            ])->save();

            return $gateway;
        });

        $this->announce($gateway, $actor, 'payment_gateway_keys_saved', 'saved new API keys for');

        return $gateway;
    }

    public function testConnection(TenantPaymentGateway $gateway): bool
    {
        $passed = $this->registry->get($gateway->provider)->testConnection($gateway->credentials);

        $gateway->update($passed
            ? ['verified_at' => now()]
            : ['verified_at' => null, 'is_active' => false]);

        return $passed;
    }

    public function activate(TenantPaymentGateway $gateway, User $actor): void
    {
        if (!$gateway->verified_at) {
            throw new \DomainException('Test the connection successfully before activating this gateway.');
        }

        DB::transaction(function () use ($gateway, $actor) {
            TenantPaymentGateway::where('tenant_id', $gateway->tenant_id)
                ->where('id', '!=', $gateway->id)
                ->update(['is_active' => false]);

            $gateway->update(['is_active' => true, 'updated_by_user_id' => $actor->id]);
        });

        $this->announce($gateway, $actor, 'payment_gateway_activated', 'activated');
    }

    public function deactivate(TenantPaymentGateway $gateway, User $actor): void
    {
        $gateway->update(['is_active' => false, 'updated_by_user_id' => $actor->id]);

        $this->announce($gateway, $actor, 'payment_gateway_deactivated', 'deactivated');
    }

    public function remove(TenantPaymentGateway $gateway, User $actor): void
    {
        $inFlight = OnlinePayment::withoutGlobalScope('tenant')
            ->where('gateway_id', $gateway->id)
            ->where('mode', TenantPaymentGateway::MODE_LIVE)
            ->where('status', OnlinePayment::PENDING)
            ->where('created_at', '>', now()->subDay())
            ->exists();

        if ($inFlight) {
            throw new \DomainException('A customer started a payment in the last 24 hours that is not yet confirmed. Deactivate the gateway now, and remove the keys later.');
        }

        $gateway->delete();

        $this->announce($gateway, $actor, 'payment_gateway_removed', 'removed the keys for');
    }

    /** The ledger account holding money the gateway has collected but not yet paid out. */
    private function clearingAccount(Tenant $tenant): Account
    {
        $accounts = fn () => Account::withoutGlobalScope('tenant')->where('tenant_id', $tenant->id);

        if ($existing = $accounts()->where('name', self::CLEARING_ACCOUNT_NAME)->where('type', 'asset')->first()) {
            return $existing;
        }

        // The company may already use 1005 for something else.
        $taken = $accounts()->pluck('code')->all();
        $code  = 1005;
        while (in_array((string) $code, $taken, true)) {
            $code++;
        }

        return Account::create([
            'tenant_id' => $tenant->id,
            'code'      => (string) $code,
            'name'      => self::CLEARING_ACCOUNT_NAME,
            'type'      => 'asset',
            'sub_type'  => 'other_asset',
            'is_system' => true,
        ]);
    }

    /** Audit the change and tell every company admin. Never includes key values. */
    private function announce(TenantPaymentGateway $gateway, User $actor, string $event, string $action): void
    {
        $label = $this->registry->get($gateway->provider)->label();

        AuditLog::record($event, $gateway, [], [
            'provider' => $gateway->provider,
            'mode'     => $gateway->mode,
        ], 'payments,security');

        $admins = User::where('tenant_id', $gateway->tenant_id)
            ->where('role', User::ROLE_ADMIN)
            ->where('is_active', true)
            ->get();

        foreach ($admins as $admin) {
            try {
                Mail::to($admin->email)->send(new PaymentGatewayChanged(
                    $admin->name, $actor->name, $action, $label, $gateway->mode
                ));
            } catch (\Throwable $e) {
                report($e); // a mail outage must not undo a key change or a deactivation
            }
        }
    }
}
