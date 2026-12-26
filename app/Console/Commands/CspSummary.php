<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class CspSummary extends Command
{
    protected $signature = 'csp:summary {--top=40 : Rows to show}';
    protected $description = 'Group the recorded CSP violation reports by directive, blocked source and page';

    public function handle(): int
    {
        $files = glob(storage_path('logs/csp*.log')) ?: [];
        $rows  = [];

        foreach ($files as $file) {
            foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
                if (! preg_match('/csp\s+(\{.*\})\s*\[?/', $line, $m) || ! ($d = json_decode($m[1], true))) {
                    continue;
                }
                $key = ($d['directive'] ?? '?') . ' | ' . ($d['blocked'] ?? '') . ' | ' . ($d['page'] ?? '');
                $rows[$key] = ($rows[$key] ?? 0) + 1;
            }
        }

        if (! $rows) {
            $this->info('No CSP reports recorded.');
            return self::SUCCESS;
        }

        arsort($rows);
        $this->table(['Count', 'Directive | Blocked | Page'], collect($rows)->take((int) $this->option('top'))->map(fn ($n, $k) => [$n, $k])->values()->all());

        return self::SUCCESS;
    }
}
