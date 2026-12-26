<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Artisan;
use Illuminate\View\View;
use Spatie\Backup\BackupDestination\BackupDestination;
use Spatie\Backup\BackupDestination\BackupDestinationFactory;
use Spatie\Backup\Config\Config;
use Spatie\Backup\Tasks\Monitor\BackupDestinationStatus;
use Spatie\Backup\Tasks\Monitor\BackupDestinationStatusFactory;

class BackupController extends Controller
{
    public function index(): View
    {
        $statuses = $this->getBackupStatuses();

        return view('superadmin.backups.index', compact('statuses'));
    }

    public function runNow(): RedirectResponse
    {
        try {
            // Runs synchronously with QUEUE_CONNECTION=sync.
            // When queues go async, this will dispatch to the background automatically.
            Artisan::queue('backup:run --only-db');

            return redirect()->route('superadmin.backups.index')
                ->with('success', 'Backup started. Refresh in a moment to see the new entry.');
        } catch (\Throwable $e) {
            return redirect()->route('superadmin.backups.index')
                ->with('error', 'Failed to start backup: ' . $e->getMessage());
        }
    }

    private function getBackupStatuses(): array
    {
        try {
            // spatie/laravel-backup v10 takes a typed Config object, bound in the container.
            $config = app(Config::class);

            // Every destination disk gets the same health checks as the first monitor entry.
            $statuses = BackupDestinationStatusFactory::createForSingleMonitor([
                'name'         => $config->backup->name,
                'disks'        => $config->backup->destination->disks,
                'healthChecks' => $config->monitoredBackups->monitorBackups[0]->healthChecks ?? [],
            ]);
        } catch (\Throwable $e) {
            return [$this->failedRow('unknown', $e->getMessage())];
        }

        // One unreachable disk (e.g. SFTP offline) must not hide the others.
        return $statuses->map(function (BackupDestinationStatus $status) {
            $destination = $status->backupDestination();

            try {
                $files = $destination->backups()->map(fn ($b) => [
                    'name'       => basename($b->path()),
                    'date'       => $b->date()->toDateTimeString(),
                    'age_hours'  => round($b->date()->diffInHours(now())),
                    'size_bytes' => (int) $b->sizeInBytes(),
                    'size_human' => $this->formatBytes((int) $b->sizeInBytes()),
                ])->sortByDesc('date')->values()->toArray();

                $healthy = $status->isHealthy(); // populates failureMessages()

                return [
                    'disk'           => $destination->diskName(),
                    'healthy'        => $healthy,
                    'health_message' => $status->failureMessages()->pluck('message')->implode(', '),
                    'backup_count'   => count($files),
                    'newest_backup'  => $files[0] ?? null,
                    'total_size'     => $this->formatBytes((int) $destination->usedStorage()),
                    'files'          => $files,
                ];
            } catch (\Throwable $e) {
                return $this->failedRow($destination->diskName(), $e->getMessage());
            }
        })->values()->toArray();
    }

    private function failedRow(string $disk, string $message): array
    {
        return [
            'disk'           => $disk,
            'healthy'        => false,
            'health_message' => $message,
            'backup_count'   => 0,
            'newest_backup'  => null,
            'total_size'     => '—',
            'files'          => [],
        ];
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes < 1024) return "{$bytes} B";
        if ($bytes < 1048576) return round($bytes / 1024, 1) . ' KB';
        if ($bytes < 1073741824) return round($bytes / 1048576, 2) . ' MB';
        return round($bytes / 1073741824, 2) . ' GB';
    }
}
