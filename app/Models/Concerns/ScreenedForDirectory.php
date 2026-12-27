<?php

namespace App\Models\Concerns;

use App\Support\DirectoryScreen;

/**
 * Items whose text matches the watch list are held back from the public directory until we check
 * them. They stay on sale in the owner's own shop. Models define directoryText().
 */
trait ScreenedForDirectory
{
    /** Name and description, exactly as the public would see them. */
    abstract public function directoryText(): string;

    public function screenForDirectory(): void
    {
        // Rewording an item must not undo a moderator's decision or shoppers' reports.
        if ($this->directory_hold === self::DIR_HIDDEN || $this->heldByReports()) {
            return;
        }

        $term = DirectoryScreen::match($this->directoryText());

        $this->directory_hold        = $term === null ? null : self::DIR_HELD;
        $this->directory_hold_reason = $term === null ? null : "Contains \"{$term}\"";
    }

    public function heldByReports(): bool
    {
        return $this->directory_hold === self::DIR_HELD && ! str_starts_with((string) $this->directory_hold_reason, 'Contains ');
    }
}
