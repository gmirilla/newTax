<?php

namespace App\Console\Commands;

use App\Services\DatabaseExportService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use ZipArchive;

class DatabaseImport extends Command
{
    protected $signature = 'db:import
                            {file         : Path to the NaijaBooks export ZIP file}
                            {--dry-run    : Validate and report without modifying the database}
                            {--skip-files : Import database tables only; skip uploaded files}
                            {--force      : Required when APP_ENV is not "local"}';

    protected $description = 'Import a NaijaBooks export ZIP onto a fresh database (use after php artisan migrate)';

    public function handle(): int
    {
        set_time_limit(0);

        // ── Safety guard ──────────────────────────────────────────────────────
        if (app()->environment() !== 'local' && !$this->option('force')) {
            $this->error('This command refuses to run on non-local environments without --force.');
            $this->line('Run: php artisan db:import {file} --force');
            return self::FAILURE;
        }

        $zipPath = $this->argument('file');

        if (!file_exists($zipPath)) {
            $this->error("File not found: {$zipPath}");
            return self::FAILURE;
        }

        // ── Open ZIP ──────────────────────────────────────────────────────────
        $zip = new ZipArchive();

        if ($zip->open($zipPath) !== true) {
            $this->error("Could not open ZIP file: {$zipPath}");
            return self::FAILURE;
        }

        // ── Validate metadata ─────────────────────────────────────────────────
        $metadataJson = $zip->getFromName('metadata.json');

        if ($metadataJson === false) {
            $this->error('Invalid export file: metadata.json not found.');
            $zip->close();
            return self::FAILURE;
        }

        $metadata = json_decode($metadataJson, true);

        if (!isset($metadata['tables'], $metadata['row_counts'], $metadata['exported_at'])) {
            $this->error('Invalid export file: metadata.json is malformed.');
            $zip->close();
            return self::FAILURE;
        }

        $tables    = $metadata['tables'];
        $rowCounts = $metadata['row_counts'];
        $totalRows = array_sum($rowCounts);

        // Exports made on MariaDB before 28 December 2026 held uploaded files but no records.
        if ($tables === []) {
            $this->error('This export holds no database records. Make a new export and use that instead.');
            $zip->close();
            return self::FAILURE;
        }

        foreach ($tables as $table) {
            if ($zip->locateName("tables/{$table}.json") === false) {
                $this->error("Invalid export file: the data for {$table} is missing.");
                $zip->close();
                return self::FAILURE;
            }
        }

        // ── Report ────────────────────────────────────────────────────────────
        $this->info("Export details:");
        $this->table(
            ['Key', 'Value'],
            [
                ['Exported at',   $metadata['exported_at']],
                ['App version',   $metadata['app_version'] ?? 'unknown'],
                ['Tables',        count($tables)],
                ['Total rows',    number_format($totalRows)],
                ['Files',         $metadata['files']['total_files'] ?? 0],
                ['Files size',    $this->formatBytes($metadata['files']['total_file_size_bytes'] ?? 0)],
            ]
        );

        if ($this->option('dry-run')) {
            $this->newLine();
            $this->info('[dry-run] No changes made.');
            $zip->close();
            return self::SUCCESS;
        }

        // ── Confirm ───────────────────────────────────────────────────────────
        if (!$this->option('force')) {
            $this->newLine();
            $this->warn('This will EMPTY all tables and replace all data on this database.');
            if (!$this->confirm('Continue?')) {
                $this->line('Aborted.');
                $zip->close();
                return self::SUCCESS;
            }
        }

        // ── Import tables ─────────────────────────────────────────────────────
        $this->newLine();
        $this->info('Importing tables…');

        // Rows go in alphabetical table order, so foreign keys cannot be checked row by row.
        // MariaDB: switched off for this connection. PostgreSQL: checked together at the end.
        $pgsql = DB::getDriverName() === 'pgsql';

        try {
            if (! $pgsql) {
                DB::statement('SET FOREIGN_KEY_CHECKS = 0');
            }

            DB::transaction(function () use ($zip, $tables, $rowCounts, $pgsql) {
                $foreignKeys = $pgsql ? $this->postgresForeignKeys() : [];
                foreach ($foreignKeys as $fk) {
                    DB::statement("ALTER TABLE {$fk->tbl} ALTER CONSTRAINT {$fk->name} DEFERRABLE");
                }

                $present = [];
                foreach ($tables as $table) {
                    if (Schema::hasTable($table)) {
                        $present[] = $table;
                    } else {
                        $this->warn("  Skipped (table not found): {$table}");
                    }
                }

                // Empty everything before loading anything: PostgreSQL's CASCADE would also
                // empty tables already loaded, and MariaDB cannot roll a TRUNCATE back.
                if ($pgsql) {
                    $list = implode(', ', array_map(fn ($t) => DB::getQueryGrammar()->wrapTable($t), $present));
                    DB::statement("TRUNCATE {$list} CASCADE");
                    DB::statement('SET CONSTRAINTS ALL DEFERRED');
                } else {
                    foreach ($present as $table) {
                        DB::table($table)->delete();
                    }
                }

                foreach ($present as $table) {
                    $rows    = json_decode($zip->getFromName("tables/{$table}.json"), true, 512, JSON_THROW_ON_ERROR);
                    $columns = array_flip(DatabaseExportService::storedColumns($table));
                    $all     = array_flip(Schema::getColumnListing($table));

                    foreach (array_chunk($rows, 500) as $chunk) {
                        // Leave out generated columns. A column this database lacks still causes an error.
                        DB::table($table)->insert(array_map(
                            fn ($row) => array_filter($row, fn ($c) => isset($columns[$c]) || ! isset($all[$c]), ARRAY_FILTER_USE_KEY),
                            $chunk
                        ));
                    }

                    $loaded = DB::table($table)->count();
                    if ($loaded !== (int) ($rowCounts[$table] ?? $loaded)) {
                        throw new \RuntimeException("{$table} has {$loaded} rows, expected {$rowCounts[$table]}.");
                    }

                    $this->line($loaded ? "  ✓ {$table} (" . number_format($loaded) . ' rows)' : "  — {$table} (empty)");
                }

                if ($pgsql) {
                    DB::statement('SET CONSTRAINTS ALL IMMEDIATE'); // checks every link now
                    foreach ($foreignKeys as $fk) {
                        DB::statement("ALTER TABLE {$fk->tbl} ALTER CONSTRAINT {$fk->name} NOT DEFERRABLE");
                    }
                }
            });
        } catch (\Throwable $e) {
            $this->error('Import failed, nothing was changed: ' . $e->getMessage());
            $zip->close();

            return self::FAILURE;
        } finally {
            if (! $pgsql) {
                DB::statement('SET FOREIGN_KEY_CHECKS = 1');
            }
        }

        // MariaDB moves its own counters forward when rows are inserted.
        if ($pgsql) {
            $this->newLine();
            $this->info('Resetting PostgreSQL sequences…');
            $this->resetSequences($tables);
        }

        // ── Extract files ─────────────────────────────────────────────────────
        if (!$this->option('skip-files')) {
            $this->newLine();
            $this->info('Extracting uploaded files…');
            $this->extractFiles($zip);
        }

        $zip->close();

        $this->newLine();
        $this->info('Import complete.');

        return self::SUCCESS;
    }

    /** Foreign keys that are normally checked at once, with names quoted for use in SQL. */
    private function postgresForeignKeys(): array
    {
        return DB::select("
            SELECT CAST(conrelid AS regclass) AS tbl, quote_ident(conname) AS name
            FROM pg_constraint
            WHERE contype = 'f' AND NOT condeferrable
              AND connamespace = (SELECT oid FROM pg_namespace WHERE nspname = current_schema())
        ");
    }

    private function resetSequences(array $tables): void
    {
        foreach ($tables as $table) {
            if (!Schema::hasTable($table) || !Schema::hasColumn($table, 'id')) {
                continue;
            }

            try {
                $seq = DB::selectOne(
                    "SELECT pg_get_serial_sequence(?, 'id') AS seq",
                    [$table]
                );

                if (!$seq || !$seq->seq) {
                    continue;
                }

                $max = DB::table($table)->max('id') ?? 0;
                DB::statement("SELECT setval(?, ?)", [$seq->seq, max((int) $max, 1)]);
                $this->line("  ✓ Reset sequence: {$table} → {$max}");
            } catch (\Throwable) {
                // Table uses UUID or non-serial PK — nothing to reset
            }
        }
    }

    private function extractFiles(ZipArchive $zip): void
    {
        // zip prefix => folder it is restored into
        $targets = [
            'files/public/'  => storage_path('app/public'),
            'files/private/' => storage_path('app/private'),
        ];
        $extracted = 0;

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entry = $zip->getNameIndex($i);

            foreach ($targets as $prefix => $root) {
                if (!str_starts_with($entry, $prefix)) {
                    continue;
                }

                $relative = substr($entry, strlen($prefix));

                if (str_ends_with($entry, '/') || $relative === '' || str_contains($relative, '..')) {
                    continue 2;
                }

                $targetPath = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
                $targetDir  = dirname($targetPath);

                if (!is_dir($targetDir)) {
                    mkdir($targetDir, 0755, true);
                }

                file_put_contents($targetPath, $zip->getFromIndex($i));
                $extracted++;
                continue 2;
            }
        }

        $this->line("  ✓ {$extracted} files extracted to storage/app/");
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes < 1024) return "{$bytes} B";
        if ($bytes < 1048576) return round($bytes / 1024, 1) . ' KB';
        return round($bytes / 1048576, 2) . ' MB';
    }
}
