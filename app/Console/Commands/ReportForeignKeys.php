<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Read-only. Production's older tables were created as MyISAM, which ignores
 * foreign keys, so the keys the migrations declare were never created there.
 * This lists which are missing and which rows would stop them being added.
 * It changes nothing.
 */
class ReportForeignKeys extends Command
{
    protected $signature = 'db:foreign-key-report {--all : Also list keys that already exist}';

    protected $description = 'List foreign keys the migrations declare but this database lacks, with the orphan rows that block them';

    public function handle(): int
    {
        $intended = json_decode(file_get_contents(database_path('foreign-keys.json')), true);

        $existing = [];
        foreach (Schema::getTables() as $table) {
            foreach (Schema::getForeignKeys($table['name']) as $fk) {
                $existing[$table['name'] . '.' . $fk['columns'][0]] = true;
            }
        }

        $rows = [];
        $present = 0;
        $skipped = 0;

        foreach ($intended as $fk) {
            ['table' => $table, 'column' => $column, 'references_table' => $parent, 'references_column' => $parentColumn] = $fk;

            if (!Schema::hasColumn($table, $column) || !Schema::hasTable($parent)) {
                $skipped++;
                continue;
            }

            if (isset($existing["{$table}.{$column}"])) {
                $present++;
                if ($this->option('all')) {
                    $rows[] = [$table, $column, $parent, $fk['on_delete'], 'exists', ''];
                }
                continue;
            }

            $orphans = DB::table("{$table} as child")
                ->leftJoin("{$parent} as parent", "parent.{$parentColumn}", '=', "child.{$column}")
                ->whereNotNull("child.{$column}")
                ->whereNull("parent.{$parentColumn}")
                ->count();

            $rows[] = [$table, $column, $parent, $fk['on_delete'], 'MISSING', $orphans];
        }

        $missing = collect($rows)->where(4, 'MISSING');
        $blocked = $missing->filter(fn ($row) => $row[5] > 0);

        if ($rows) {
            $this->table(['Table', 'Column', 'References', 'On delete', 'Status', 'Orphan rows'], $rows);
        }

        $this->newLine();
        $this->line("Present: {$present}   Missing: {$missing->count()}   Missing and blocked by orphan rows: {$blocked->count()}   Not applicable here: {$skipped}");

        if ($missing->isNotEmpty()) {
            $this->line('Nothing was changed. "On delete" shows what each key would do once added: cascade removes child rows, restrict blocks the delete.');
        }

        return self::SUCCESS;
    }
}
