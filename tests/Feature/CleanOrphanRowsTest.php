<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CleanOrphanRowsTest extends TestCase
{
    use RefreshDatabase;

    private const DEAD = 987654; // a company that no longer exists

    private Tenant $live;
    private User $liveUser;

    protected function setUp(): void
    {
        parent::setUp();

        $plan = Plan::create(['slug' => 'p-' . uniqid(), 'name' => 'P', 'price_monthly' => 0, 'is_active' => true, 'limits' => []]);
        $this->live = Tenant::create([
            'name' => 'Live Co', 'slug' => 'live-' . uniqid(), 'email' => uniqid() . '@test.ng',
            'tax_category' => 'small', 'annual_turnover' => 1, 'currency' => 'NGN', 'is_active' => true, 'plan_id' => $plan->id,
        ]);
        $this->liveUser = $this->user($this->live->id, 'live@test.ng');

        // Production's state: these keys do not exist.
        foreach ([['customers', 'tenant_id'], ['users', 'tenant_id'], ['audit_logs', 'tenant_id'], ['audit_logs', 'user_id'],
                  ['invoices', 'tenant_id'], ['invoices', 'customer_id']] as [$table, $column]) {
            $name = collect(Schema::getForeignKeys($table))->firstWhere('columns', [$column])['name'];
            DB::statement("ALTER TABLE {$table} DROP CONSTRAINT {$name}");
        }
    }

    private function user(?int $tenantId, string $email, bool $superadmin = false): User
    {
        return User::forceCreate([
            'tenant_id' => $tenantId, 'name' => 'U', 'email' => $email, 'password' => bcrypt('x'),
            'role' => 'admin', 'is_active' => true, 'is_superadmin' => $superadmin,
        ]);
    }

    private function customer(int $tenantId, string $name): Customer
    {
        return Customer::create(['tenant_id' => $tenantId, 'name' => $name, 'is_company' => true, 'is_active' => true]);
    }

    private function invoice(int $tenantId, int $customerId, string $number): int
    {
        return DB::table('invoices')->insertGetId([
            'tenant_id' => $tenantId, 'customer_id' => $customerId, 'invoice_number' => $number,
            'invoice_date' => now(), 'due_date' => now()->addDay(), 'created_by' => $this->liveUser->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function log(?int $tenantId, ?int $userId): void
    {
        DB::table('audit_logs')->insert([
            'tenant_id' => $tenantId, 'user_id' => $userId, 'event' => 'test', 'auditable_type' => 'x', 'auditable_id' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_a_preview_changes_nothing(): void
    {
        $this->customer(self::DEAD, 'Orphan');
        $this->user(self::DEAD, 'dead@test.ng');
        $this->log(self::DEAD, null);

        $this->artisan('db:clean-orphans')
            ->expectsOutputToContain('PREVIEW only')
            ->assertSuccessful();

        $this->assertSame(1, DB::table('customers')->where('tenant_id', self::DEAD)->count());
        $this->assertSame(1, DB::table('users')->where('tenant_id', self::DEAD)->count());
        $this->assertSame(1, DB::table('audit_logs')->where('tenant_id', self::DEAD)->count());
    }

    public function test_applying_needs_the_backup_confirmation(): void
    {
        $this->customer(self::DEAD, 'Orphan');

        $this->artisan('db:clean-orphans --apply')
            ->expectsConfirmation('Have you taken a full backup, and do you want to change the data now?', 'no')
            ->assertFailed();

        $this->assertSame(1, DB::table('customers')->where('tenant_id', self::DEAD)->count());
    }

    public function test_apply_deletes_orphans_and_empties_logs_but_keeps_everything_else(): void
    {
        $kept     = $this->customer($this->live->id, 'Kept');
        $this->customer(self::DEAD, 'Orphan');
        $this->user(self::DEAD, 'dead@test.ng');
        $platform = $this->user(null, 'platform@test.ng', true);
        $this->log(self::DEAD, null);            // company gone: kept, company emptied
        $this->log($this->live->id, 424242);     // user gone: kept, user emptied

        $this->artisan('db:clean-orphans --apply')
            ->expectsConfirmation('Have you taken a full backup, and do you want to change the data now?', 'yes')
            ->assertSuccessful();

        $this->assertSame(0, DB::table('customers')->where('name', 'Orphan')->count());
        $this->assertNotNull(DB::table('customers')->find($kept->id));
        $this->assertSame(0, DB::table('users')->where('email', 'dead@test.ng')->count());
        $this->assertNotNull(DB::table('users')->find($platform->id));
        $this->assertNotNull(DB::table('users')->find($this->liveUser->id));
        $this->assertSame(2, DB::table('audit_logs')->count());
        $this->assertSame(0, DB::table('audit_logs')->where('tenant_id', self::DEAD)->count());
        $this->assertSame(0, DB::table('audit_logs')->where('user_id', 424242)->count());
        $this->assertSame(1, DB::table('audit_logs')->where('tenant_id', $this->live->id)->count());
    }

    public function test_a_row_still_needed_by_a_live_record_is_left_alone(): void
    {
        $orphan = $this->customer(self::DEAD, 'Orphan with a live invoice');
        $this->invoice($this->live->id, $orphan->id, 'INV-LIVE');

        $this->artisan('db:clean-orphans --apply')
            ->expectsConfirmation('Have you taken a full backup, and do you want to change the data now?', 'yes')
            ->expectsOutputToContain('NOT TOUCHED')
            ->assertSuccessful();

        $this->assertNotNull(DB::table('customers')->find($orphan->id));
    }

    public function test_children_go_before_the_rows_they_depend_on(): void
    {
        $orphan = $this->customer(self::DEAD, 'Dead customer');
        $this->invoice(self::DEAD, $orphan->id, 'INV-DEAD');

        $this->artisan('db:clean-orphans --apply')
            ->expectsConfirmation('Have you taken a full backup, and do you want to change the data now?', 'yes')
            ->assertSuccessful();

        $this->assertSame(0, DB::table('customers')->where('tenant_id', self::DEAD)->count());
        $this->assertSame(0, DB::table('invoices')->where('tenant_id', self::DEAD)->count());
    }

    public function test_the_preview_also_follows_the_order(): void
    {
        $orphan = $this->customer(self::DEAD, 'Dead customer');
        $this->invoice(self::DEAD, $orphan->id, 'INV-DEAD');

        $this->artisan('db:clean-orphans')
            ->doesntExpectOutputToContain('NOT TOUCHED')
            ->assertSuccessful();
    }

    public function test_a_clean_database_has_nothing_to_do(): void
    {
        $this->artisan('db:clean-orphans')
            ->expectsOutputToContain('No orphan rows found')
            ->assertSuccessful();
    }
}
