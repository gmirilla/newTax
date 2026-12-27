<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** "Listed since" date, and the owner's choice to show how many orders the shop has completed. */
return new class extends Migration
{
    /** Re-runnable: MariaDB cannot roll back a half-applied schema change. */
    public function up(): void
    {
        if (! Schema::hasColumn('storefronts', 'directory_listed_since')) {
            Schema::table('storefronts', fn (Blueprint $t) => $t->timestamp('directory_listed_since')->nullable());
        }
        if (! Schema::hasColumn('storefronts', 'directory_show_orders')) {
            Schema::table('storefronts', fn (Blueprint $t) => $t->boolean('directory_show_orders')->default(false));
        }

        // directory_approved_at moves each time an edit is approved, so it is only a starting point.
        DB::table('storefronts')
            ->where('directory_opt_in', true)->whereNull('directory_listed_since')->whereNotNull('directory_approved_at')
            ->update(['directory_listed_since' => DB::raw('directory_approved_at')]);
    }

    public function down(): void
    {
        // Left as a no-op: dropping columns cannot be rolled back safely on MariaDB.
    }
};
