<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Support\SensitiveData;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * One-off clean-up of secrets captured before SensitiveData masking existed.
 * Audit rows are otherwise immutable; this rewrites only the sensitive values.
 */
class ScrubAuditSecrets extends Command
{
    protected $signature = 'audit:scrub-secrets {--dry-run : Report what would be masked without changing anything}';

    protected $description = 'Mask passwords, keys and tokens already stored in audit logs';

    public function handle(): int
    {
        $dryRun  = (bool) $this->option('dry-run');
        $rows    = 0;
        $secretRows = 0;
        $fields  = [];
        $tenants = [];
        $users   = [];

        AuditLog::query()->chunkById(500, function ($logs) use ($dryRun, &$rows, &$secretRows, &$fields, &$tenants, &$users) {
            foreach ($logs as $log) {
                $changes = [];
                $found   = [];

                foreach (['old_values', 'new_values'] as $column) {
                    $values = $log->{$column};

                    if (! is_array($values)) {
                        continue;
                    }

                    $before = $found;
                    $clean  = SensitiveData::mask($values, $found);

                    if ($found !== $before) {
                        $changes[$column] = json_encode($clean);
                    }
                }

                if (! $changes) {
                    continue;
                }

                $rows++;
                if (array_diff(array_keys($found), ['_token'])) {
                    $secretRows++;
                }
                foreach ($found as $name => $count) {
                    // The CSRF token is in every form post; it is masked but not worth reporting.
                    if ($name !== '_token') {
                        $fields[$name] = ($fields[$name] ?? 0) + $count;
                        $tenants[$log->tenant_id][$name] = true;
                        $users[$log->user_id] = true;
                    }
                }

                if (! $dryRun) {
                    DB::table('audit_logs')->where('id', $log->id)->update($changes);
                }
            }
        });

        $this->info(($dryRun ? '[dry run] Rows that would be masked: ' : 'Rows masked: ') . $rows);

        $this->info("Of those, rows holding passwords or keys: {$secretRows} (the rest held only the CSRF token).");

        if ($fields) {
            ksort($fields);
            $this->table(['Field', 'Times stored'], array_map(null, array_keys($fields), array_values($fields)));
            $this->line('Users who submitted them: ' . implode(', ', array_filter(array_keys($users))));
            $this->line('Companies affected (rotate any keys listed):');

            foreach ($tenants as $tenantId => $names) {
                $this->line("  tenant {$tenantId}: " . implode(', ', array_keys($names)));
            }
        }

        return self::SUCCESS;
    }
}
