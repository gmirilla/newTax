<?php

namespace App\Console\Commands;

use App\Services\ForeignKeyAudit;
use Illuminate\Console\Command;

/**
 * Read-only. Lists the foreign keys the migrations declare but this database
 * lacks, and the orphan rows that would stop them being added.
 */
class ReportForeignKeys extends Command
{
    protected $signature = 'db:foreign-key-report {--all : Also list keys that already exist}';

    protected $description = 'List foreign keys the migrations declare but this database lacks, with the orphan rows that block them';

    public function handle(ForeignKeyAudit $audit): int
    {
        $missing = collect($audit->missing());
        $total   = collect($audit->intended())->filter(fn ($fk) => $audit->applies($fk));
        $present = $total->count() - $missing->count();

        $rows = $missing->map(fn ($fk) => [
            $fk['table'], $fk['column'], $fk['references_table'], $fk['on_delete'], 'MISSING', $audit->orphanCount($fk),
        ])->all();

        if ($this->option('all')) {
            $existing = $audit->existing();
            foreach ($total as $fk) {
                if (isset($existing["{$fk['table']}.{$fk['column']}"])) {
                    $rows[] = [$fk['table'], $fk['column'], $fk['references_table'], $fk['on_delete'], 'exists', ''];
                }
            }
        }

        if ($rows) {
            $this->table(['Table', 'Column', 'References', 'On delete', 'Status', 'Orphan rows'], $rows);
        }

        $blocked = collect($rows)->where(4, 'MISSING')->filter(fn ($row) => $row[5] > 0)->count();

        $this->newLine();
        $this->line("Present: {$present}   Missing: {$missing->count()}   Missing and blocked by orphan rows: {$blocked}   Not applicable here: " . (count($audit->intended()) - $total->count()));

        if ($missing->isNotEmpty()) {
            $this->line('Nothing was changed. "On delete" shows what each key would do once added: cascade removes child rows, restrict blocks the delete.');
        }

        return self::SUCCESS;
    }
}
