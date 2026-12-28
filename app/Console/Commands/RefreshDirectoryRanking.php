<?php

namespace App\Console\Commands;

use App\Models\DirectoryFeature;
use App\Services\DirectoryRanking;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RefreshDirectoryRanking extends Command
{
    protected $signature = 'directory:refresh-ranking';

    protected $description = 'Regroup directory listings by how complete and active they are, and clear out old records';

    public function handle(DirectoryRanking $ranking): int
    {
        $this->info('Checked ' . $ranking->refresh() . ' listing(s).');

        DB::table('directory_stats')->where('day', '<', now()->subMonths(13)->toDateString())->delete();
        // Checkouts nobody finished. Kept a month in case a slow bank transfer still arrives.
        DirectoryFeature::where('status', DirectoryFeature::PENDING)->where('created_at', '<', now()->subDays(30))->delete();

        return self::SUCCESS;
    }
}
