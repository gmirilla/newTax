<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Receipts used to be saved on the public disk, where anyone with the link could open them.
 * This moves existing ones to the private disk. The app finds them there automatically.
 */
class MakeReceiptsPrivate extends Command
{
    protected $signature = 'receipts:make-private {--dry-run : Only list what would move}';

    protected $description = 'Move expense receipts from the public disk to the private disk';

    public function handle(): int
    {
        $public  = Storage::disk('public');
        $private = Storage::disk('local');
        $moved   = 0;

        foreach ($public->allFiles('receipts') as $path) {
            $this->line(($this->option('dry-run') ? 'would move ' : 'moving ') . $path);

            if ($this->option('dry-run')) {
                $moved++;
                continue;
            }

            if ($private->exists($path) || $private->put($path, $public->get($path))) {
                $public->delete($path);
                $moved++;
            } else {
                $this->error("Could not copy {$path}; left where it is.");
            }
        }

        $this->info(($this->option('dry-run') ? 'Would move ' : 'Moved ') . "{$moved} receipt file(s).");
        $this->warn('Also delete any copy under public_html/storage/receipts (deploy.sh now leaves it out and removes it).');

        return self::SUCCESS;
    }
}
