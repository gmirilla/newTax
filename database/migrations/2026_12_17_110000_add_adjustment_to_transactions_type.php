<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Stock gains and losses (InventoryItemController::adjust) post a journal of
 * type 'adjustment', which the type column never allowed, so every stock
 * adjustment that carries a value failed. Add the missing type.
 *
 * Safe to run again: each statement replaces the whole definition.
 */
return new class extends Migration
{
    private const TYPES = [
        'sale', 'purchase', 'expense', 'income',
        'payment', 'receipt', 'journal', 'tax_payment',
        'payroll', 'bank_transfer', 'opening_balance', 'reversal',
    ];

    public function up(): void
    {
        $this->setTypes([...self::TYPES, 'adjustment']);
    }

    public function down(): void
    {
        DB::table('transactions')->where('type', 'adjustment')->update(['type' => 'journal']);

        $this->setTypes(self::TYPES);
    }

    private function setTypes(array $types): void
    {
        $list = "'" . implode("','", $types) . "'";

        match (DB::getDriverName()) {
            'mysql', 'mariadb' => DB::statement("ALTER TABLE transactions MODIFY COLUMN `type` ENUM({$list}) NOT NULL"),
            'sqlite' => null, // stored as plain text, no constraint to change
            default => $this->replaceCheck($list),
        };
    }

    private function replaceCheck(string $list): void
    {
        DB::statement('ALTER TABLE transactions DROP CONSTRAINT IF EXISTS transactions_type_check');
        DB::statement("ALTER TABLE transactions ADD CONSTRAINT transactions_type_check CHECK (type IN ({$list}))");
    }
};
