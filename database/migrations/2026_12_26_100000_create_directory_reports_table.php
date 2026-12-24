<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Re-runnable: MariaDB cannot roll back a half-applied schema change. */
    public function up(): void
    {
        if (Schema::hasTable('directory_reports')) {
            return;
        }

        Schema::create('directory_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('storefront_id')->constrained('storefronts')->cascadeOnDelete();
            $table->string('reason', 30);
            $table->string('details', 1000)->nullable();
            // Salted hash of the reporter's IP and browser, so one person counts once and no IP is stored.
            $table->string('reporter_hash', 64);
            $table->string('status', 20)->default('open'); // open, dismissed, actioned
            $table->timestamps();

            $table->unique(['storefront_id', 'reporter_hash']);
            $table->index(['storefront_id', 'status']);
        });
    }

    public function down(): void
    {
        // Left as a no-op: dropping tables cannot be rolled back safely on MariaDB.
    }
};
