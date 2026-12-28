<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use ZipArchive;

class DatabaseExportService
{
    // Tables that hold ephemeral, security-sensitive, environment-specific, or
    // driver-internal state that must not be migrated to a new server.
    private const EXCLUDED_TABLES = [
        'migrations',
        'cache',
        'cache_locks',
        'sessions',
        'jobs',
        'failed_jobs',
        'job_batches',
        'telescope_entries',
        'telescope_entries_tags',
        'telescope_monitoring',
        'password_reset_tokens',
        'personal_access_tokens',
        'sqlite_sequence',   // SQLite internal sequence tracker
    ];

    private const CHUNK_SIZE = 500;

    /** Return every non-excluded table name in the database, alphabetically. */
    public function getExportableTables(): array
    {
        // Only the connected schema: 'public' on PostgreSQL, the database itself on MariaDB.
        $tables = Schema::getTableListing(Schema::getCurrentSchemaName(), schemaQualified: false);
        sort($tables);

        return array_values(array_filter(
            $tables,
            fn($t) => !in_array($t, self::EXCLUDED_TABLES, true)
        ));
    }

    /** Return row counts for the given tables. */
    public function getTableRowCounts(array $tables): array
    {
        $counts = [];
        foreach ($tables as $table) {
            $counts[$table] = DB::table($table)->count();
        }
        return $counts;
    }

    /** Return the total byte size of all files under storage/app/public/. */
    public function getStorageFileSize(): int
    {
        $total = 0;
        $publicPath = storage_path('app/public');

        if (!is_dir($publicPath)) {
            return 0;
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($publicPath, \RecursiveDirectoryIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $total += $file->getSize();
            }
        }

        return $total;
    }

    /**
     * Build the export ZIP at the given path.
     *
     * The ZIP contains:
     *   metadata.json
     *   tables/{table}.json   — one file per exportable table
     *   files/public/**       — mirror of storage/app/public/
     *
     * @param  callable|null  $onProgress  fn(string $step, int $count)
     */
    public function buildExportZip(string $zipPath, ?callable $onProgress = null): array
    {
        $tables    = $this->getExportableTables();
        $rowCounts = $this->getTableRowCounts($tables);

        if ($tables === []) {
            throw new \RuntimeException('Export stopped: no database tables were found.');
        }

        $zip = new ZipArchive();

        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException("Could not create ZIP file at {$zipPath}");
        }

        // ── Tables ────────────────────────────────────────────────────────────
        foreach ($tables as $table) {
            $json = $this->exportTable($table);
            $zip->addFromString("tables/{$table}.json", $json);

            if ($onProgress) {
                $onProgress($table, $rowCounts[$table]);
            }
        }

        // ── Uploaded files ────────────────────────────────────────────────────
        $filesStats = $this->addStorageFilesToZip($zip);

        if ($onProgress) {
            $onProgress('files', $filesStats['total_files']);
        }

        // ── Metadata ──────────────────────────────────────────────────────────
        $metadata = json_encode([
            'app_version'     => config('app.version', '1.0.0'),
            'laravel_version' => app()->version(),
            'exported_at'     => now()->toIso8601String(),
            'tables'          => $tables,
            'row_counts'      => $rowCounts,
            'files'           => $filesStats,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

        $zip->addFromString('metadata.json', $metadata);
        $zip->close();

        return [
            'tables'    => $tables,
            'row_counts' => $rowCounts,
            'files'     => $filesStats,
        ];
    }

    /** Ensure the exports directory exists and return its path. */
    public function getExportDirectory(): string
    {
        $dir = storage_path('app/exports');

        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        return $dir;
    }

    /** Delete any export ZIPs older than $hoursOld hours. */
    public function cleanOldExports(int $hoursOld = 24): void
    {
        $dir = storage_path('app/exports');

        if (!is_dir($dir)) {
            return;
        }

        foreach (glob($dir . DIRECTORY_SEPARATOR . '*.zip') as $file) {
            if (filemtime($file) < time() - ($hoursOld * 3600)) {
                @unlink($file);
            }
        }
    }

    // ── Private helpers ───────────────────────────────────────────────────────

    private function exportTable(string $table): string
    {
        $rows    = [];
        $columns = self::storedColumns($table);
        $hasId   = in_array('id', $columns, true);

        if ($hasId) {
            // chunk() requires an orderBy; use id for large tables to keep memory bounded.
            DB::table($table)->select($columns)->orderBy('id')->chunk(self::CHUNK_SIZE, function ($chunk) use (&$rows) {
                foreach ($chunk as $row) {
                    $rows[] = (array) $row;
                }
            });
        } else {
            // Pivot / lookup tables without a serial id are typically small — load directly.
            $rows = array_map(fn($r) => (array) $r, DB::table($table)->select($columns)->get()->all());
        }

        // Without the exception, one unreadable value would silently export the table as empty.
        return json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    /** Column names that hold data. The database works out generated columns itself and refuses inserts into them. */
    public static function storedColumns(string $table): array
    {
        return array_column(array_filter(Schema::getColumns($table), fn ($c) => $c['generation'] === null), 'name');
    }

    private function addStorageFilesToZip(ZipArchive $zip): array
    {
        $receiptsCount = 0;
        $logosCount    = 0;
        $totalFiles    = 0;
        $totalBytes    = 0;

        // Public files, and receipts, which are private since the security audit.
        $roots = [
            ['path' => storage_path('app/public'),           'prefix' => 'files/public/'],
            ['path' => storage_path('app/private/receipts'), 'prefix' => 'files/private/receipts/'],
        ];

        foreach ($roots as $root) {
            if (!is_dir($root['path'])) {
                continue;
            }

            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($root['path'], \RecursiveDirectoryIterator::SKIP_DOTS)
            );

            foreach ($iterator as $file) {
                if (!$file->isFile()) {
                    continue;
                }

                $realPath = $file->getPathname();
                $relative = $root['prefix'] . str_replace('\\', '/', substr($realPath, strlen($root['path']) + 1));

                $zip->addFile($realPath, $relative);

                $totalBytes += $file->getSize();
                $totalFiles++;

                if (str_contains($relative, 'receipts/')) {
                    $receiptsCount++;
                } elseif (str_contains($relative, '/logos/')) {
                    $logosCount++;
                }
            }
        }

        return [
            'receipts_count'        => $receiptsCount,
            'logos_count'           => $logosCount,
            'total_files'           => $totalFiles,
            'total_file_size_bytes' => $totalBytes,
        ];
    }
}
