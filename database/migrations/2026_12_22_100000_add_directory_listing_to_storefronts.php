<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Re-runnable: MariaDB cannot roll back a half-applied schema change. */
    public function up(): void
    {
        Schema::table('storefronts', function (Blueprint $table) {
            if (! Schema::hasColumn('storefronts', 'directory_opt_in')) {
                $table->boolean('directory_opt_in')->default(false);
            }
            if (! Schema::hasColumn('storefronts', 'directory_status')) {
                // none, pending, approved, rejected, suspended (checked in PHP, not as an enum)
                $table->string('directory_status', 20)->default('none');
            }
            foreach ([
                'directory_name'     => fn () => $table->string('directory_name', 120)->nullable(),
                'directory_tagline'  => fn () => $table->string('directory_tagline', 160)->nullable(),
                'directory_category' => fn () => $table->string('directory_category', 40)->nullable(),
                'directory_keywords' => fn () => $table->string('directory_keywords', 255)->nullable(),
                'directory_city'     => fn () => $table->string('directory_city', 80)->nullable(),
                'directory_state'    => fn () => $table->string('directory_state', 40)->nullable(),
                'directory_review_note' => fn () => $table->text('directory_review_note')->nullable(),
                'directory_submitted_at'      => fn () => $table->timestamp('directory_submitted_at')->nullable(),
                'directory_approved_at'       => fn () => $table->timestamp('directory_approved_at')->nullable(),
                'directory_terms_accepted_at' => fn () => $table->timestamp('directory_terms_accepted_at')->nullable(),
            ] as $column => $add) {
                if (! Schema::hasColumn('storefronts', $column)) {
                    $add();
                }
            }
            foreach (['directory_show_whatsapp' => true, 'directory_show_phone' => false, 'directory_show_address' => false] as $column => $default) {
                if (! Schema::hasColumn('storefronts', $column)) {
                    $table->boolean($column)->default($default);
                }
            }
            if (! Schema::hasColumn('storefronts', 'directory_reviewed_by')) {
                $table->unsignedBigInteger('directory_reviewed_by')->nullable();
            }
        });

        Schema::table('storefronts', function (Blueprint $table) {
            if (! Schema::hasIndex('storefronts', 'storefronts_directory_state_idx')) {
                $table->index(['directory_status', 'directory_state'], 'storefronts_directory_state_idx');
            }
            if (! Schema::hasIndex('storefronts', 'storefronts_directory_category_idx')) {
                $table->index(['directory_status', 'directory_category'], 'storefronts_directory_category_idx');
            }
        });
    }

    public function down(): void
    {
        // Intentionally left as a no-op: dropping columns on MariaDB cannot be rolled back safely.
    }
};
