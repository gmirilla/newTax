<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Plan;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SafeForeignKeysMigrationTest extends TestCase
{
    use RefreshDatabase;

    private function migration(): object
    {
        return require database_path('migrations/2026_12_17_120000_add_safe_foreign_keys.php');
    }

    private function dropKey(string $table, string $column): void
    {
        $name = collect(Schema::getForeignKeys($table))->firstWhere('columns', [$column])['name'];
        DB::statement("ALTER TABLE {$table} DROP CONSTRAINT {$name}");
    }

    private function hasKey(string $table, string $column): bool
    {
        return collect(Schema::getForeignKeys($table))->contains(fn ($fk) => $fk['columns'] === [$column]);
    }

    public function test_a_database_that_already_has_its_keys_is_left_alone(): void
    {
        $this->migration()->up();

        $this->assertTrue($this->hasKey('customers', 'tenant_id'));
    }

    public function test_missing_keys_are_added_with_the_right_delete_rule(): void
    {
        $this->dropKey('customers', 'tenant_id');   // cascade
        $this->dropKey('invoices', 'bank_account_id'); // set null

        $this->migration()->up();

        foreach ([['customers', 'tenant_id', 'cascade'], ['invoices', 'bank_account_id', 'set null']] as [$table, $column, $rule]) {
            $key = collect(Schema::getForeignKeys($table))->first(fn ($fk) => $fk['columns'] === [$column]);
            $this->assertNotNull($key, "{$table}.{$column} was not added");
            $this->assertSame($rule, $key['on_delete']);
        }
    }

    public function test_it_refuses_while_orphans_exist_and_changes_nothing(): void
    {
        $plan = Plan::create(['slug' => 'p-' . uniqid(), 'name' => 'P', 'price_monthly' => 0, 'is_active' => true, 'limits' => []]);
        Tenant::create([
            'name' => 'Co', 'slug' => 'co-' . uniqid(), 'email' => uniqid() . '@test.ng',
            'tax_category' => 'small', 'annual_turnover' => 1, 'currency' => 'NGN', 'is_active' => true, 'plan_id' => $plan->id,
        ]);
        $this->dropKey('customers', 'tenant_id');
        $this->dropKey('invoices', 'bank_account_id');
        Customer::create(['tenant_id' => 987654, 'name' => 'Orphan', 'is_company' => true, 'is_active' => true]);

        try {
            $this->migration()->up();
            $this->fail('The migration should have refused to run.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('customers.tenant_id (1)', $e->getMessage());
            $this->assertStringContainsString('db:clean-orphans', $e->getMessage());
        }

        $this->assertFalse($this->hasKey('customers', 'tenant_id'));
        $this->assertFalse($this->hasKey('invoices', 'bank_account_id'), 'nothing may be half applied');
    }

    public function test_the_keys_that_restrict_a_delete_are_not_added(): void
    {
        $this->dropKey('invoices', 'customer_id'); // restrict

        $this->migration()->up();

        $this->assertFalse($this->hasKey('invoices', 'customer_id'));
    }
}
