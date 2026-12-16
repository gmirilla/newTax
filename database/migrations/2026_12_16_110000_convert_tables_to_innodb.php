<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * MyISAM ignores transactions and foreign keys: a failed save leaves a half
 * written ledger, and InnoDB tables cannot reference it. Convert what is left.
 * Does nothing on PostgreSQL or where every table is already InnoDB.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        $tables = DB::select(
            "SELECT TABLE_NAME AS name FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE' AND ENGINE <> 'InnoDB'"
        );

        foreach ($tables as $table) {
            // DYNAMIC allows the long utf8mb4 index keys that older row formats reject.
            DB::statement('ALTER TABLE `' . str_replace('`', '``', $table->name) . '` ENGINE=InnoDB ROW_FORMAT=DYNAMIC');
        }
    }

    public function down(): void
    {
        // Deliberately not reversed: going back to MyISAM would lose transaction safety.
    }
};
