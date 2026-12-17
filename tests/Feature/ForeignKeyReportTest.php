<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Plan;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ForeignKeyReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_complete_database_reports_nothing_missing(): void
    {
        $this->artisan('db:foreign-key-report')
            ->expectsOutputToContain('Missing: 0')
            ->assertSuccessful();
    }

    public function test_a_missing_key_is_listed_with_its_orphan_rows_and_nothing_is_changed(): void
    {
        $plan = Plan::create(['slug' => 'p-' . uniqid(), 'name' => 'P', 'price_monthly' => 0, 'is_active' => true, 'limits' => []]);
        Tenant::create([
            'name' => 'Co', 'slug' => 'co-' . uniqid(), 'email' => uniqid() . '@test.ng',
            'tax_category' => 'small', 'annual_turnover' => 1, 'currency' => 'NGN', 'is_active' => true, 'plan_id' => $plan->id,
        ]);

        // Recreate what production has: no key, and a row pointing at nothing.
        $constraint = collect(Schema::getForeignKeys('customers'))->firstWhere('columns', ['tenant_id'])['name'];
        DB::statement("ALTER TABLE customers DROP CONSTRAINT {$constraint}");
        Customer::create(['tenant_id' => 987654, 'name' => 'Orphan', 'is_company' => true, 'is_active' => true]);
        $before = DB::table('customers')->count();

        $this->artisan('db:foreign-key-report')
            ->expectsOutputToContain('Missing: 1   Missing and blocked by orphan rows: 1')
            ->assertSuccessful();

        $this->assertSame($before, DB::table('customers')->count());
    }
}
