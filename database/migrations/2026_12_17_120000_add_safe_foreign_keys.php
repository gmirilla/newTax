<?php

use App\Services\ForeignKeyAudit;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Adds the foreign keys that production lacks because its older tables were
 * MyISAM. Only keys that cannot block a delete are added here ("cascade" and
 * "set null"); the ones that restrict a delete are left until each delete
 * screen has been checked.
 *
 * It refuses to start if any of these keys would meet orphan rows, so nothing
 * is half applied. Run `php artisan db:clean-orphans` (preview), then with
 * --apply, first. Safe to run again: keys already present are skipped.
 */
return new class extends Migration
{
    public function up(): void
    {
        $audit   = new ForeignKeyAudit();
        $targets = array_values(array_filter(
            $audit->missing(),
            fn ($fk) => in_array($fk['on_delete'], ['cascade', 'set null'], true)
        ));

        if (!$targets) {
            return;
        }

        $this->assertInnoDb($targets);

        $blocked = [];
        foreach ($targets as $fk) {
            if (($rows = $audit->orphanCount($fk)) > 0) {
                $blocked[] = "{$fk['table']}.{$fk['column']} ({$rows})";
            }
        }

        if ($blocked) {
            throw new RuntimeException(
                'Cannot add foreign keys: rows point at records that no longer exist in ' . implode(', ', $blocked)
                . '. Back up the database, then run `php artisan db:clean-orphans` to preview and `php artisan db:clean-orphans --apply` to clean, and migrate again. Nothing was changed.'
            );
        }

        foreach ($targets as $fk) {
            Schema::table($fk['table'], function (Blueprint $table) use ($fk) {
                $foreign = $table->foreign($fk['column'])->references($fk['references_column'])->on($fk['references_table']);

                $fk['on_delete'] === 'cascade' ? $foreign->cascadeOnDelete() : $foreign->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        // The earlier migrations declare these keys; nothing to undo here.
    }

    /** MyISAM would accept the statement and silently ignore the key. */
    private function assertInnoDb(array $targets): void
    {
        if (!in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        $tables = collect($targets)->flatMap(fn ($fk) => [$fk['table'], $fk['references_table']])->unique()->all();

        $notInnoDb = DB::table('information_schema.TABLES')
            ->where('TABLE_SCHEMA', DB::getDatabaseName())
            ->whereIn('TABLE_NAME', $tables)
            ->where('ENGINE', '!=', 'InnoDB')
            ->pluck('TABLE_NAME')->all();

        if ($notInnoDb) {
            throw new RuntimeException('These tables are not InnoDB, so foreign keys would be ignored: ' . implode(', ', $notInnoDb) . '. Run the convert_tables_to_innodb migration first.');
        }
    }
};
