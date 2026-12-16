<?php

namespace Tests\Feature;

use App\Models\ErrorEvent;
use App\Models\Plan;
use App\Models\SubscriptionEvent;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Support\ErrorRecorder;
use App\Support\QueueHealth;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class InternalMetricsTest extends TestCase
{
    use RefreshDatabase;

    private Plan $free;
    private Plan $growth;
    private User $superadmin;

    protected function setUp(): void
    {
        parent::setUp();

        // 10:00 UTC on the 16th; "yesterday" in Lagos is the 15th.
        Carbon::setTestNow(Carbon::parse('2026-12-16 10:00:00', 'UTC'));
        QueueHealth::recordHeartbeat();

        $this->free = Plan::firstOrCreate(['slug' => 'free'], ['name' => 'Free', 'price_monthly' => 0, 'is_active' => true, 'limits' => []]);
        $this->growth = Plan::create(['slug' => 'growth-' . uniqid(), 'name' => 'Growth', 'price_monthly' => 10_000, 'is_active' => true, 'limits' => []]);

        $this->superadmin = $this->user($this->tenant('Platform Co'), ['is_superadmin' => true]);
    }

    private function tenant(string $name, array $attributes = []): Tenant
    {
        return Tenant::create(array_merge([
            'name' => $name, 'slug' => Str::slug($name) . '-' . uniqid(), 'email' => Str::slug($name) . '@test.ng',
            'tax_category' => 'small', 'annual_turnover' => 0, 'currency' => 'NGN', 'is_active' => true,
            'plan_id' => $this->free->id, 'subscription_status' => 'active',
        ], $attributes));
    }

    private function user(Tenant $tenant, array $attributes = []): User
    {
        return User::forceCreate(array_merge([
            'tenant_id' => $tenant->id, 'name' => 'Admin', 'email' => 'u' . uniqid() . '@test.ng',
            'password' => bcrypt('password'), 'role' => 'admin', 'is_active' => true, 'email_verified_at' => now(),
        ], $attributes));
    }

    private function token(?User $user = null, array $abilities = ['metrics:read']): string
    {
        return ($user ?? $this->superadmin)->createToken('metrics', $abilities, now()->addDay())->plainTextToken;
    }

    private function fetch(string $route, array $query = [], ?string $token = null)
    {
        return $this->withToken($token ?? $this->token())->getJson(route("internal.metrics.$route", $query));
    }

    private function yesterday(): Carbon
    {
        return Carbon::parse('2026-12-15 12:00:00', 'UTC');
    }

    // ── Access ───────────────────────────────────────────────────────────────

    public function test_no_token_and_wrong_token_are_refused(): void
    {
        $this->getJson(route('internal.metrics.daily'))->assertUnauthorized();
        $this->fetch('daily', [], 'not-a-token')->assertUnauthorized();
        $this->fetch('alerts', [], '999|nope')->assertUnauthorized();
    }

    public function test_general_api_token_of_a_superadmin_is_refused(): void
    {
        $this->fetch('daily', [], $this->token(null, ['*']))->assertUnauthorized();
    }

    public function test_non_superadmin_and_demoted_superadmin_are_refused(): void
    {
        $plain = $this->user($this->tenant('Other Co'));
        $this->fetch('daily', [], $this->token($plain))->assertUnauthorized();

        $token = $this->token();
        $this->superadmin->forceFill(['is_superadmin' => false])->save();
        $this->fetch('daily', [], $token)->assertUnauthorized();
    }

    public function test_expired_token_is_refused(): void
    {
        $token = $this->superadmin->createToken('metrics', ['metrics:read'], now()->subMinute())->plainTextToken;

        $this->fetch('daily', [], $token)->assertUnauthorized();
    }

    public function test_superadmin_token_is_admitted(): void
    {
        $response = $this->fetch('daily')->assertOk()->assertJsonPath('period.date', '2026-12-15');

        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
    }

    public function test_metrics_token_does_not_work_on_the_general_api(): void
    {
        $this->withToken($this->token())->deleteJson('/api/v1/auth/token')->assertUnauthorized();

        // Control: an ordinary token on the same route is let in.
        $this->app['auth']->forgetGuards();
        // (The tenant middleware may then redirect a superadmin; only authentication matters here.)
        $status = $this->withToken($this->token(null, ['*']))->deleteJson('/api/v1/auth/token')->status();
        $this->assertNotSame(401, $status);
    }

    public function test_bad_parameters_return_422(): void
    {
        $this->fetch('daily', ['date' => 'yesterday'])->assertStatus(422);
        $this->fetch('alerts', ['since' => 'not a date'])->assertStatus(422);
    }

    public function test_token_command_only_serves_superadmins(): void
    {
        $plain = $this->user($this->tenant('Cmd Co'));

        $this->artisan('metrics:token', ['email' => $plain->email])->assertFailed();
        $this->artisan('metrics:token', ['email' => $this->superadmin->email])->assertSuccessful();
        $this->artisan('metrics:token', ['email' => $this->superadmin->email])->assertSuccessful();

        $this->assertSame(1, $this->superadmin->tokens()->where('name', 'metrics')->count());
    }

    // ── Subscription history ─────────────────────────────────────────────────

    public function test_subscription_changes_are_recorded(): void
    {
        $tenant = $this->tenant('History Co');

        $tenant->assignPlan($this->growth, 'trialing', null, now()->addDays(14));
        $tenant->assignPlan($this->free, 'active');                  // trial ran out
        $tenant->assignPlan($this->growth, 'active', now()->addMonth());
        $tenant->update(['subscription_status' => 'suspended']);     // renewal failed
        $tenant->update(['subscription_status' => 'active']);
        $tenant->update(['subscription_status' => 'cancelled']);
        $tenant->assignPlan($this->free, 'active');                  // already counted as cancelled

        $this->assertSame(
            ['trial_started', 'trial_ended', 'suspended', 'cancelled'],
            SubscriptionEvent::where('tenant_id', $tenant->id)->orderBy('id')->pluck('event')->all(),
        );
    }

    public function test_paid_to_free_is_a_downgrade_and_trial_to_paid_is_not_an_event(): void
    {
        $paid = $this->tenant('Paid Co', ['plan_id' => $this->growth->id]);
        $paid->assignPlan($this->free, 'active');

        $converting = $this->tenant('Convert Co', ['plan_id' => $this->growth->id, 'subscription_status' => 'trialing', 'trial_ends_at' => now()->addDay()]);
        $converting->assignPlan($this->growth, 'active', now()->addMonth());

        $this->assertSame(['downgraded'], SubscriptionEvent::where('tenant_id', $paid->id)->pluck('event')->all());
        $this->assertSame(['trial_started'], SubscriptionEvent::where('tenant_id', $converting->id)->pluck('event')->all());
    }

    // ── Daily digest ─────────────────────────────────────────────────────────

    public function test_digest_uses_lagos_day_boundaries(): void
    {
        // 23:30 UTC on the 14th is already the 15th in Lagos; 23:30 UTC on the 15th is the 16th.
        $this->tenant('In Co')->forceFill(['created_at' => '2026-12-14 23:30:00'])->save();
        $this->tenant('Out Co')->forceFill(['created_at' => '2026-12-15 23:30:00'])->save();

        $names = collect($this->fetch('daily')->json('signups.items'))->pluck('company');

        $this->assertTrue($names->contains('In Co'));
        $this->assertFalse($names->contains('Out Co'));
    }

    public function test_digest_lists_trials_expiring_and_renewals_due(): void
    {
        $this->tenant('Soon Co', ['subscription_status' => 'trialing', 'trial_ends_at' => now()->addDays(2)]);
        $this->tenant('Later Co', ['subscription_status' => 'trialing', 'trial_ends_at' => now()->addDays(5)]);
        $this->tenant('Renew Co', ['plan_id' => $this->growth->id, 'subscription_expires_at' => now()->addDays(6)]);
        $this->tenant('Far Co', ['plan_id' => $this->growth->id, 'subscription_expires_at' => now()->addDays(20)]);
        $this->tenant('Free Co', ['subscription_expires_at' => now()->addDays(2)]);

        $data = $this->fetch('daily')->assertOk()->json();

        $this->assertSame(['Soon Co'], array_column($data['trials_expiring']['items'], 'company'));
        $this->assertSame(2, $data['trials_expiring']['items'][0]['days_left']);
        $this->assertSame(['Renew Co'], array_column($data['renewals_due']['items'], 'company'));
    }

    public function test_digest_reports_conversions_revenue_and_cancellations(): void
    {
        $new = $this->tenant('New Payer', ['plan_id' => $this->growth->id]);
        $old = $this->tenant('Old Payer', ['plan_id' => $this->growth->id]);
        $this->user($new, ['email' => 'boss@newpayer.ng']);

        foreach ([[$old, '2026-11-10 09:00:00', 10_000], [$old, $this->yesterday(), 10_000], [$new, $this->yesterday(), 15_000]] as [$tenant, $at, $amount]) {
            $tenant->subscriptionPayments()->create([
                'plan_id' => $this->growth->id, 'amount' => $amount, 'type' => 'subscription', 'status' => 'success', 'paid_at' => $at,
            ]);
        }
        $old->subscriptionPayments()->create(['plan_id' => $this->growth->id, 'amount' => 999, 'type' => 'subscription', 'status' => 'failed', 'paid_at' => $this->yesterday()]);

        Carbon::setTestNow($this->yesterday());
        $old->update(['subscription_status' => 'cancelled']);
        Carbon::setTestNow(Carbon::parse('2026-12-16 10:00:00', 'UTC'));

        $data = $this->fetch('daily')->assertOk()->json();

        $this->assertSame(['New Payer'], array_column($data['conversions']['items'], 'company'));
        $this->assertSame('boss@newpayer.ng', $data['conversions']['items'][0]['admin_email']);
        $this->assertEquals(25_000, $data['revenue']['day']['total']);
        $this->assertEquals(25_000, $data['revenue']['month_to_date']['total']);
        $this->assertSame('Growth', $data['revenue']['day']['by_plan'][0]['plan']);
        $this->assertSame(['Old Payer'], array_column($data['cancellations']['items'], 'company'));
    }

    // ── Alerts ───────────────────────────────────────────────────────────────

    public function test_alerts_are_empty_when_all_is_well(): void
    {
        $this->fetch('alerts')->assertOk()->assertJsonPath('count', 0);
    }

    public function test_alerts_cover_failed_payments_webhooks_jobs_and_queue(): void
    {
        $tenant = $this->tenant('Broke Co', ['paystack_customer_id' => 'CUS_1']);

        $payment = WebhookEvent::create([
            'source' => 'paystack', 'event_type' => 'invoice.payment_failed', 'event_id' => '1', 'status' => 'processed',
            'payload' => ['data' => ['amount' => 1_000_000, 'customer' => ['customer_code' => 'CUS_1'], 'authorization' => ['last4' => '4081']]],
        ]);
        $webhook = WebhookEvent::create([
            'source' => 'paystack', 'event_type' => 'charge.success', 'event_id' => '2', 'status' => 'failed',
            'payload' => [], 'attempts' => 5, 'error_message' => 'No plan for someone@secret.ng',
        ]);
        DB::table('failed_jobs')->insert([
            'uuid' => 'abc', 'connection' => 'database', 'queue' => 'default',
            'payload' => json_encode(['displayName' => 'App\\Jobs\\SendInvoiceEmail']),
            'exception' => "RuntimeException: cannot mail buyer@secret.ng\n#0 trace", 'failed_at' => now()->subMinutes(5),
        ]);
        \Illuminate\Support\Facades\Cache::forget(QueueHealth::CACHE_KEY);

        $response = $this->fetch('alerts')->assertOk();
        $ids      = array_column($response->json('alerts'), 'id');

        $this->assertEqualsCanonicalizing(
            ["payment_failed:{$payment->id}", "webhook_failed:{$webhook->id}", 'job_failed:abc', 'queue_down:2026-12-16'],
            $ids,
        );
        $this->assertStringContainsString('Broke Co', $response->getContent());
        $this->assertStringNotContainsString('secret.ng', $response->getContent());
        $this->assertStringNotContainsString('4081', $response->getContent());
        $this->assertSame($tenant->id, collect($response->json('alerts'))->firstWhere('type', 'payment_failed')['details']['tenant_id']);
    }

    public function test_reported_exceptions_are_counted_redacted_and_alerted(): void
    {
        $error = new \RuntimeException("Bad value 'Ada Obi' for ada@client.ng\nDETAIL: secret row");

        ErrorRecorder::record($error);
        ErrorRecorder::record($error);

        $this->assertSame(1, ErrorEvent::count());
        $this->assertSame(2, ErrorEvent::first()->occurrences);

        $alerts = collect($this->fetch('alerts')->json('alerts'));

        $this->assertSame(['new_error'], $alerts->pluck('type')->all());
        $this->assertStringNotContainsString('Ada Obi', ErrorEvent::first()->message);
        $this->assertStringNotContainsString('client.ng', ErrorEvent::first()->message);
        $this->assertStringNotContainsString('secret row', ErrorEvent::first()->message);
    }

    public function test_report_helper_feeds_the_error_table(): void
    {
        report(new \LogicException('wired up'));

        $this->assertSame(1, ErrorEvent::where('exception_class', \LogicException::class)->count());
    }

    public function test_error_spike_fires_only_above_the_threshold_and_old_errors_are_not_new(): void
    {
        $row = ['fingerprint' => str_repeat('a', 40), 'exception_class' => 'RuntimeException', 'location' => 'app/X.php:1'];

        ErrorEvent::create($row + ['bucket_at' => now()->subDays(2), 'occurrences' => 1]);
        $recent = ErrorEvent::create($row + ['bucket_at' => now()->subMinutes(30), 'occurrences' => 10]);

        $this->fetch('alerts')->assertJsonPath('count', 0);

        $recent->update(['occurrences' => 11]);

        $this->assertSame(['error_spike'], array_column($this->fetch('alerts')->json('alerts'), 'type'));
    }
}
