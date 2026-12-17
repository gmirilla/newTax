<?php

namespace App\Console\Commands;

use App\Services\ForeignKeyAudit;
use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Removes rows left behind by companies deleted straight from the database,
 * doing what the foreign keys would have done at the time:
 *   - rows whose key says "cascade" are deleted;
 *   - rows whose key says "set null" have the column emptied;
 *   - rows whose key says "restrict" are never touched, only reported.
 * A row is never deleted while another table still depends on it.
 *
 * Without --apply it only shows what it would do.
 */
class CleanOrphanRows extends Command
{
    protected $signature = 'db:clean-orphans {--apply : Change the data. Without this the command only previews}';

    protected $description = 'Remove rows that point at records which no longer exist (preview by default)';

    /**
     * A user whose company is gone cannot sign in and holds an email address
     * for nothing, so the user is deleted, not just detached. Platform admins
     * are never touched.
     */
    private const DELETE_INSTEAD_OF_NULL = ['users.tenant_id' => ['is_superadmin', false]];

    /** @var array<string, int[]> ids of rows deleted so far (or, in a preview, that would be) */
    private array $gone = [];

    private ForeignKeyAudit $audit;

    public function handle(ForeignKeyAudit $audit): int
    {
        $this->audit = $audit;
        $apply       = (bool) $this->option('apply');

        $missing = collect($audit->missing())->filter(fn ($fk) => $audit->orphanCount($fk) > 0);

        if ($missing->isEmpty()) {
            $this->info('No orphan rows found. Nothing to do.');

            return self::SUCCESS;
        }

        $deletes = $missing->filter(fn ($fk) => $this->action($fk) === 'delete')->keyBy(fn ($fk) => $this->key($fk))->all();
        $nulls   = $missing->filter(fn ($fk) => $this->action($fk) === 'null')->all();
        $review  = $missing->filter(fn ($fk) => $this->action($fk) === 'review')->all();

        $this->line($apply
            ? 'Take a full backup of the database before going on. This cannot be undone.'
            : 'PREVIEW only. Nothing is changed. Run with --apply to do it.');

        if ($apply && !$this->confirm('Have you taken a full backup, and do you want to change the data now?', false)) {
            $this->warn('Cancelled. Nothing was changed.');

            return self::FAILURE;
        }

        $report = [];

        // Pass 1: deletions, children before the rows they depend on.
        $pending = $deletes;
        do {
            $progress = false;

            foreach ($pending as $key => $fk) {
                $values = $this->orphanValues($fk);
                $ids    = $this->rowIds($fk, $values);
                $blocked = $this->blockers($fk, $ids);

                if ($blocked) {
                    continue; // a later round may clear what is in the way
                }

                if ($apply) {
                    DB::transaction(fn () => $this->deleteRows($fk, $values));
                }

                if ($ids !== null) {
                    $this->gone[$fk['table']] = array_merge($this->gone[$fk['table']] ?? [], $ids);
                }

                $report[] = [$key, 'deleted', $ids !== null ? count($ids) : '?'];
                unset($pending[$key]);
                $progress = true;
            }
        } while ($progress && $pending);

        foreach ($pending as $key => $fk) {
            $blocked = $this->blockers($fk, $this->rowIds($fk, $this->orphanValues($fk)));
            $report[] = [$key, 'NOT TOUCHED: still needed by ' . $this->describe($blocked), ''];
        }

        // Pass 2: emptied columns, counted after the deletions above.
        foreach ($nulls as $fk) {
            $values = $this->orphanValues($fk);
            $count  = $this->orphanQuery($fk)->count();

            if ($apply) {
                DB::transaction(fn () => $this->nullRows($fk, $values));
            }

            $report[] = [$this->key($fk), 'emptied', $count];
        }

        foreach ($review as $fk) {
            $report[] = [$this->key($fk), 'NOT TOUCHED: needs a person to decide (' . $fk['on_delete'] . ')', $this->audit->orphanCount($fk)];
        }

        $this->table(['Column', $apply ? 'Done' : 'Would do', 'Rows'], $report);

        if ($apply) {
            Log::info('db:clean-orphans applied', ['report' => $report]);
        } else {
            $this->line('Counts in a preview can be lower than in a real run: rows that become orphans only after the deletions are not counted yet.');
        }

        return self::SUCCESS;
    }

    private function key(array $fk): string
    {
        return "{$fk['table']}.{$fk['column']}";
    }

    private function action(array $fk): string
    {
        if (isset(self::DELETE_INSTEAD_OF_NULL[$this->key($fk)]) || $fk['on_delete'] === 'cascade') {
            return 'delete';
        }

        return $fk['on_delete'] === 'set null' ? 'null' : 'review';
    }

    /** Orphan rows, narrowed for tables with a protected kind of row. */
    private function orphanQuery(array $fk): Builder
    {
        $query = $this->audit->orphanQuery($fk);

        if ($this->action($fk) === 'delete' && isset(self::DELETE_INSTEAD_OF_NULL[$this->key($fk)])) {
            [$column, $value] = self::DELETE_INSTEAD_OF_NULL[$this->key($fk)];
            $query->where("child.{$column}", $value);
        }

        return $query;
    }

    /** The missing parent ids the orphans point at. */
    private function orphanValues(array $fk): array
    {
        return $this->orphanQuery($fk)->distinct()->pluck("child.{$fk['column']}")->all();
    }

    /** Ids of the rows that would be deleted, or null if the table has no id column. */
    private function rowIds(array $fk, array $values): ?array
    {
        if (!Schema::hasColumn($fk['table'], 'id')) {
            return null;
        }

        $ids = [];

        foreach (array_chunk($values, 500) as $chunk) {
            $query = DB::table($fk['table'])->whereIn($fk['column'], $chunk);
            $this->narrow($fk, $query);
            $ids = array_merge($ids, $query->pluck('id')->all());
        }

        return $ids;
    }

    /** Keeps protected rows out of a query on the plain (unaliased) table. */
    private function narrow(array $fk, Builder $query): void
    {
        if (isset(self::DELETE_INSTEAD_OF_NULL[$this->key($fk)])) {
            [$column, $value] = self::DELETE_INSTEAD_OF_NULL[$this->key($fk)];
            $query->where($column, $value);
        }
    }

    /**
     * Rows in other tables that still need the rows about to go: anything that
     * would be blocked or cascade-deleted. Rows that are themselves going are ignored.
     *
     * @return array<string, int> "table.column" => number of rows in the way
     */
    private function blockers(array $fk, ?array $ids): array
    {
        if ($ids === null || $ids === []) {
            return [];
        }

        $blocked = [];

        foreach ($this->audit->intended() as $dep) {
            if ($dep['references_table'] !== $fk['table'] || $dep['references_column'] !== 'id'
                || $dep['on_delete'] === 'set null' || !$this->audit->applies($dep)) {
                continue;
            }

            $hasId = Schema::hasColumn($dep['table'], 'id');
            $rows  = [];
            $count = 0;

            foreach (array_chunk($ids, 500) as $chunk) {
                $query = DB::table($dep['table'])->whereIn($dep['column'], $chunk);
                $hasId ? $rows = array_merge($rows, $query->pluck('id')->all()) : $count += $query->count();
            }

            $left = $hasId ? count(array_diff($rows, $this->gone[$dep['table']] ?? [])) : $count;

            if ($left > 0) {
                $blocked[$dep['table'] . '.' . $dep['column']] = $left;
            }
        }

        return $blocked;
    }

    private function describe(array $blocked): string
    {
        return collect($blocked)->map(fn ($n, $where) => "{$n} row(s) in {$where}")->implode(', ');
    }

    private function deleteRows(array $fk, array $values): void
    {
        foreach (array_chunk($values, 500) as $chunk) {
            // Chosen by the already-fetched missing parent ids, because MariaDB will
            // not delete from a table that a subquery is also reading.
            $query = DB::table($fk['table'])->whereIn($fk['column'], $chunk);
            $this->narrow($fk, $query);
            $query->delete();
        }
    }

    private function nullRows(array $fk, array $values): void
    {
        foreach (array_chunk($values, 500) as $chunk) {
            DB::table($fk['table'])->whereIn($fk['column'], $chunk)->update([$fk['column'] => null]);
        }
    }
}
