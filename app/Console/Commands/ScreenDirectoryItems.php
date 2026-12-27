<?php

namespace App\Console\Commands;

use App\Services\DirectoryItemModeration;
use Illuminate\Console\Command;

class ScreenDirectoryItems extends Command
{
    protected $signature = 'directory:screen-items';

    protected $description = 'Check published items against the directory watch list (run after changing the list)';

    public function handle(DirectoryItemModeration $moderation): int
    {
        $this->info($moderation->screenAll() . ' item(s) are held for a moderator to check.');

        return self::SUCCESS;
    }
}
