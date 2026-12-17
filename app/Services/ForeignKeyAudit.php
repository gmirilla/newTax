<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Compares the foreign keys the migrations declare (database/foreign-keys.json,
 * exported from a database built by them) with the keys this database really
 * has. Production's older tables were MyISAM, which ignores foreign keys, so
 * most keys were never created there.
 */
class ForeignKeyAudit
{
    private ?array $intended = null;

    /** @return array<int, array{table: string, column: string, references_table: string, references_column: string, on_delete: string}> */
    public function intended(): array
    {
        return $this->intended ??= json_decode(file_get_contents(database_path('foreign-keys.json')), true);
    }

    /** @return array<string, true> keyed "table.column" */
    public function existing(): array
    {
        $existing = [];

        foreach (Schema::getTables() as $table) {
            foreach (Schema::getForeignKeys($table['name']) as $fk) {
                $existing[$table['name'] . '.' . $fk['columns'][0]] = true;
            }
        }

        return $existing;
    }

    /** Keys that apply to this database but are not in it yet. */
    public function missing(): array
    {
        $existing = $this->existing();

        return array_values(array_filter($this->intended(), fn ($fk) => $this->applies($fk)
            && !isset($existing["{$fk['table']}.{$fk['column']}"])));
    }

    /** False when the table or column does not exist here, so the key is meaningless. */
    public function applies(array $fk): bool
    {
        return Schema::hasTable($fk['table']) && Schema::hasColumn($fk['table'], $fk['column'])
            && Schema::hasTable($fk['references_table']);
    }

    /** Rows whose parent does not exist. The child table is aliased `child`. */
    public function orphanQuery(array $fk): Builder
    {
        return DB::table("{$fk['table']} as child")
            ->leftJoin("{$fk['references_table']} as parent", "parent.{$fk['references_column']}", '=', "child.{$fk['column']}")
            ->whereNotNull("child.{$fk['column']}")
            ->whereNull("parent.{$fk['references_column']}");
    }

    public function orphanCount(array $fk): int
    {
        return $this->orphanQuery($fk)->count();
    }
}
