<?php

namespace App\Console\Commands;

use App\Mail\DirectoryItemsNotice;
use App\Models\Storefront;
use App\Services\DirectoryItemModeration;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

/**
 * Shops listed before the directory showed products agreed to a listing, not to their items
 * appearing. This tells each owner once and starts showing their items after a notice period.
 */
class AnnounceDirectoryItems extends Command
{
    protected $signature = 'directory:announce-items {--send : Email the owners and set the date (otherwise only list them)}';

    protected $description = 'Tell owners of already listed shops that their items will appear in the directory';

    public function handle(DirectoryItemModeration $moderation): int
    {
        $shops = Storefront::withoutGlobalScope('tenant')->with('tenant')
            ->where('directory_opt_in', true)->where('directory_show_items', true)->whereNull('directory_items_from')->get();

        if (! $this->option('send')) {
            $shops->each(fn ($s) => $this->line("would tell {$s->directory_name}"));
            $this->info($shops->count() . ' owner(s) to tell. Run again with --send to email them.');

            return self::SUCCESS;
        }

        $this->line($moderation->screenAll() . ' item(s) held for a check first.');

        $from   = now()->addDays((int) config('directory.items_notice_days'));
        $failed = 0;
        foreach ($shops as $shop) {
            try {
                if (! $shop->tenant?->email) {
                    throw new \RuntimeException('no email address');
                }
                Mail::to($shop->tenant->email)->send(new DirectoryItemsNotice($shop->tenant, $from));
                // Only after the email went out: no notice, no change.
                $shop->update(['directory_items_from' => $from]);
            } catch (\Throwable $e) {
                $failed++;
                $this->error("{$shop->directory_name}: {$e->getMessage()}");
            }
        }

        $this->info(($shops->count() - $failed) . ' owner(s) told. Their items appear from ' . $from->format('j F Y') . '.');

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
