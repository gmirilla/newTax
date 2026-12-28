<?php

namespace Tests\Feature\SuperAdmin;

use App\Models\Plan;
use App\Models\Tenant;
use App\Models\TenantPaymentGateway;
use App\Models\User;
use App\Services\BookkeepingService;
use App\Services\DatabaseExportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DatabaseExportTest extends TestCase
{
    use RefreshDatabase;

    private User $superadmin;
    private User $tenantAdmin;
    private ?string $zip = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->superadmin = User::forceCreate([
            'name'              => 'Super Admin',
            'email'             => 'superadmin@platform.test',
            'password'          => bcrypt('password'),
            'role'              => 'admin',
            'is_superadmin'     => true,
            'is_active'         => true,
            'email_verified_at' => now(),
        ]);

        $plan   = Plan::create([
            'name'          => 'Free',
            'slug'          => 'free',
            'price_monthly' => 0,
            'limits'        => [],
            'is_active'     => true,
            'is_public'     => true,
        ]);

        $tenant = Tenant::create([
            'name'                    => 'Test Co',
            'slug'                    => 'test-co',
            'email'                   => 'admin@testco.ng',
            'tax_category'            => 'small',
            'annual_turnover'         => 5_000_000,
            'currency'                => 'NGN',
            'is_active'               => true,
            'plan_id'                 => $plan->id,
            'subscription_status'     => 'active',
            'subscription_expires_at' => now()->addYear(),
        ]);

        $this->tenantAdmin = User::forceCreate([
            'tenant_id'         => $tenant->id,
            'name'              => 'Tenant Admin',
            'email'             => 'admin@testco.ng',
            'password'          => bcrypt('password'),
            'role'              => 'admin',
            'is_superadmin'     => false,
            'is_active'         => true,
            'email_verified_at' => now(),
        ]);
    }

    public function test_superadmin_can_view_export_index(): void
    {
        $response = $this->actingAs($this->superadmin)
            ->get(route('superadmin.database.export'));

        $response->assertOk();
        $response->assertViewIs('superadmin.database.export');
        $response->assertViewHas('tables');
        $response->assertViewHas('rowCounts');
    }

    public function test_tenant_admin_cannot_access_export_page(): void
    {
        $response = $this->actingAs($this->tenantAdmin)
            ->get(route('superadmin.database.export'));

        $response->assertForbidden();
    }

    public function test_unauthenticated_user_cannot_access_export_page(): void
    {
        $response = $this->get(route('superadmin.database.export'));

        $response->assertRedirect(route('login'));
    }

    public function test_export_post_returns_zip_stream(): void
    {
        $response = $this->actingAs($this->superadmin)
            ->post(route('superadmin.database.export.download'));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/zip');
        $this->assertStringContainsString('attachment', $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('.zip', $response->headers->get('Content-Disposition'));
    }

    public function test_export_creates_audit_log(): void
    {
        $this->actingAs($this->superadmin)
            ->post(route('superadmin.database.export.download'));

        $this->assertDatabaseHas('audit_logs', [
            'event'          => 'superadmin.database_exported',
            'auditable_type' => User::class,
            'auditable_id'   => $this->superadmin->id,
        ]);
    }

    public function test_export_index_uses_cached_row_counts(): void
    {
        Cache::put('superadmin_export_row_counts', ['plans' => 99], 300);

        $response = $this->actingAs($this->superadmin)
            ->get(route('superadmin.database.export'));

        $response->assertOk();
        $this->assertSame(['plans' => 99], $response->viewData('rowCounts'));
    }

    // ── What is in the file, and loading it again ────────────────────────────

    private function makeZip(): string
    {
        $this->zip = tempnam(sys_get_temp_dir(), 'exp');
        app(DatabaseExportService::class)->buildExportZip($this->zip);

        return $this->zip;
    }

    private function editZip(callable $edit): void
    {
        $zip = new \ZipArchive();
        $zip->open($this->zip);
        $edit($zip);
        $zip->close();
    }

    protected function tearDown(): void
    {
        if ($this->zip) {
            @unlink($this->zip);
        }
        parent::tearDown();
    }

    public function test_page_lists_this_databases_tables_and_only_those(): void
    {
        $tables = $this->actingAs($this->superadmin)->get(route('superadmin.database.export'))
            ->assertOk()->assertDontSee('No database tables were found')->viewData('tables');

        $this->assertContains('tenants', $tables);
        $this->assertContains('invoices', $tables);
        $this->assertNotContains('sessions', $tables);
        $this->assertNotContains('migrations', $tables);
        $this->assertSame($tables, array_values(array_unique($tables)));
        $this->assertEmpty(array_filter($tables, fn ($t) => ! Schema::hasTable($t)));
    }

    public function test_export_holds_the_records(): void
    {
        $this->makeZip();
        $this->editZip(function ($zip) {
            $rows = json_decode($zip->getFromName('tables/tenants.json'), true);
            $this->assertSame(['Test Co'], array_column($rows, 'name'));
            $this->assertSame(User::count(), json_decode($zip->getFromName('metadata.json'), true)['row_counts']['users']);
        });
    }

    public function test_export_downloads_even_when_jobs_are_queued(): void
    {
        config(['queue.default' => 'database']);
        $this->actingAs($this->superadmin)->post(route('superadmin.database.export.download'))
            ->assertOk()->assertHeader('Content-Type', 'application/zip');
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_an_export_can_be_loaded_again_completely(): void
    {
        $tenant = $this->tenantAdmin->tenant;
        app(BookkeepingService::class)->provisionDefaultAccounts($tenant);
        // Has a generated column on MariaDB.
        TenantPaymentGateway::withoutGlobalScope('tenant')->forceCreate(['tenant_id' => $tenant->id, 'provider' => 'paystack', 'mode' => 'test',
            'credentials' => ['secret_key' => 'sk_test_x'], 'secret_last4' => 'st_x', 'webhook_token' => 'w', 'is_active' => true]);
        $accounts = DB::table('accounts')->count();
        $this->assertGreaterThan(0, $accounts);
        $this->makeZip();

        DB::table('accounts')->delete();
        DB::table('tenants')->where('id', $tenant->id)->update(['name' => 'Changed']);
        DB::table('plans')->insert(['name' => 'Extra', 'slug' => 'extra', 'price_monthly' => 1, 'limits' => '[]']);

        $this->artisan('db:import', ['file' => $this->zip, '--force' => true, '--skip-files' => true])->assertSuccessful();

        // Tables early in the alphabet must survive the loading of the ones they point to.
        $this->assertSame($accounts, DB::table('accounts')->count());
        $this->assertSame('Test Co', DB::table('tenants')->value('name'));
        $this->assertDatabaseMissing('plans', ['slug' => 'extra']);
        $this->assertDatabaseCount('tenant_payment_gateways', 1);
        if (DB::getDriverName() === 'pgsql') {
            $this->assertSame(0, DB::table('pg_constraint')->where('contype', 'f')->where('condeferrable', true)->count());
        }
        // New records get new numbers.
        $this->assertGreaterThan($tenant->id, DB::table('tenants')->insertGetId(['name' => 'New', 'slug' => 'new', 'email' => 'n@example.test']));
    }

    public function test_a_failed_import_changes_nothing(): void
    {
        $users = User::count();
        $this->makeZip();
        $this->editZip(fn ($zip) => $zip->addFromString('tables/users.json', '[{"no_such_column":1}]'));
        $this->artisan('db:import', ['file' => $this->zip, '--force' => true, '--skip-files' => true])->assertFailed();
        $this->assertDatabaseCount('users', $users);
        $this->assertDatabaseCount('tenants', 1);

        $this->editZip(fn ($zip) => $zip->addFromString('tables/users.json', '[]'));
        $this->artisan('db:import', ['file' => $this->zip, '--force' => true, '--skip-files' => true])->assertFailed();
        $this->assertDatabaseCount('users', $users);

        $this->editZip(fn ($zip) => $zip->deleteName('tables/users.json'));
        $this->artisan('db:import', ['file' => $this->zip, '--force' => true, '--skip-files' => true])
            ->expectsOutputToContain('is missing')->assertFailed();
        $this->assertDatabaseCount('users', $users);
    }

    public function test_an_old_export_without_records_is_refused(): void
    {
        $this->makeZip();
        $this->editZip(fn ($zip) => $zip->addFromString('metadata.json', json_encode(['tables' => [], 'row_counts' => [], 'exported_at' => 'x'])));
        $this->artisan('db:import', ['file' => $this->zip, '--dry-run' => true, '--force' => true])
            ->expectsOutputToContain('holds no database records')->assertFailed();
    }
}
