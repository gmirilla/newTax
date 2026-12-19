<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Support\SensitiveData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AuditSecretMaskingTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $plan = Plan::create([
            'slug' => 'audit-' . uniqid(), 'name' => 'Audit', 'price_monthly' => 1000,
            'is_active' => true, 'limits' => ['firs' => true],
        ]);
        $this->tenant = Tenant::create([
            'name' => 'Audit Co', 'slug' => 'audit-co-' . uniqid(), 'email' => 'audit@test.ng',
            'tax_category' => 'small', 'annual_turnover' => 0, 'currency' => 'NGN', 'is_active' => true,
            'plan_id' => $plan->id, 'subscription_status' => 'active', 'subscription_expires_at' => now()->addYear(),
        ]);
        $this->admin = User::forceCreate([
            'tenant_id' => $this->tenant->id, 'name' => 'Admin', 'email' => 'a' . uniqid() . '@test.ng',
            'password' => bcrypt('OldSecret123!'), 'role' => 'admin', 'is_active' => true, 'email_verified_at' => now(),
        ]);
    }

    private function storedAuditText(): string
    {
        return DB::table('audit_logs')->get(['old_values', 'new_values'])->toJson();
    }

    public function test_password_change_does_not_store_any_password(): void
    {
        $this->actingAs($this->admin)->put(route('profile.password'), [
            'current_password' => 'OldSecret123!',
            'password' => 'NewSecret456!', 'password_confirmation' => 'NewSecret456!',
        ]);

        $log = AuditLog::where('user_id', $this->admin->id)->latest('id')->firstOrFail();

        $this->assertSame('[REDACTED]', $log->new_values['current_password']);
        $this->assertStringNotContainsString('OldSecret123!', $this->storedAuditText());
        $this->assertStringNotContainsString('NewSecret456!', $this->storedAuditText());
    }

    public function test_e_invoicing_keys_are_not_stored(): void
    {
        $this->actingAs($this->admin)->post(route('settings.firs.store'), [
            'service_id' => 'SVC-PLAIN-1', 'api_key' => 'APIKEY-PLAIN-2', 'secret_key' => 'SECRET-PLAIN-3',
            'public_key' => 'PUBKEY-PLAIN-4', 'certificate' => 'CERT-PLAIN-5',
            'environment' => 'sandbox', 'current_password' => 'OldSecret123!',
        ])->assertSessionDoesntHaveErrors();

        $stored = $this->storedAuditText();

        $this->assertStringContainsString('REDACTED', $stored);
        foreach (['SVC-PLAIN-1', 'APIKEY-PLAIN-2', 'SECRET-PLAIN-3', 'PUBKEY-PLAIN-4', 'CERT-PLAIN-5'] as $secret) {
            $this->assertStringNotContainsString($secret, $stored);
        }
    }

    public function test_masking_covers_nested_and_future_fields_and_leaves_the_rest(): void
    {
        $masked = SensitiveData::mask([
            'name' => 'Ada', 'keywords' => 'tax', 'shipping' => 'pin code area', 'email' => 'a@b.ng',
            'admin_password' => 'x', 'webhook_secret' => 'y', 'secretKey' => 'z',
            'gateway' => ['live' => ['api_key' => 'k', 'mode' => 'live']],
            'employees' => [['bvn' => '22200011122']],
            'empty_token' => '',
        ]);

        $this->assertSame('Ada', $masked['name']);
        $this->assertSame('tax', $masked['keywords']);
        $this->assertSame('pin code area', $masked['shipping']);
        $this->assertSame('a@b.ng', $masked['email']);
        $this->assertSame(SensitiveData::MASK, $masked['admin_password']);
        $this->assertSame(SensitiveData::MASK, $masked['webhook_secret']);
        $this->assertSame(SensitiveData::MASK, $masked['secretKey']);
        $this->assertSame(SensitiveData::MASK, $masked['gateway']['live']['api_key']);
        $this->assertSame('live', $masked['gateway']['live']['mode']);
        $this->assertSame(SensitiveData::MASK, $masked['employees'][0]['bvn']);
        $this->assertSame('', $masked['empty_token']);
    }

    private function oldLeakedRow(): AuditLog
    {
        return AuditLog::create([
            'tenant_id' => $this->tenant->id, 'user_id' => $this->admin->id, 'event' => 'updated',
            'auditable_type' => 'Http\\Request', 'auditable_id' => 0,
            'new_values' => ['_token' => 'csrf', 'current_password' => 'LEAKED-PASS', 'name' => 'Kept'],
            'old_values' => ['secret_key' => 'LEAKED-KEY'],
        ]);
    }

    public function test_scrub_dry_run_changes_nothing(): void
    {
        $this->oldLeakedRow();

        $this->artisan('audit:scrub-secrets', ['--dry-run' => true])
            ->expectsOutputToContain('Rows that would be masked: 1')
            ->assertSuccessful();

        $this->assertStringContainsString('LEAKED-PASS', $this->storedAuditText());
    }

    public function test_scrub_masks_old_rows_once_and_keeps_other_values(): void
    {
        $log = $this->oldLeakedRow();

        $this->artisan('audit:scrub-secrets')->expectsOutputToContain('Rows masked: 1')->assertSuccessful();

        $log->refresh();
        $this->assertSame(SensitiveData::MASK, $log->new_values['current_password']);
        $this->assertSame(SensitiveData::MASK, $log->old_values['secret_key']);
        $this->assertSame('Kept', $log->new_values['name']);
        $this->assertStringNotContainsString('LEAKED', $this->storedAuditText());

        $this->artisan('audit:scrub-secrets')->expectsOutputToContain('Rows masked: 0')->assertSuccessful();
    }
}
