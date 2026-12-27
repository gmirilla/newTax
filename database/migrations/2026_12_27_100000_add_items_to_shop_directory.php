<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Products and services in the Shop Directory: owner switch, item moderation, thumbnails, item reports. */
return new class extends Migration
{
    /** Re-runnable: MariaDB cannot roll back a half-applied schema change. */
    public function up(): void
    {
        $this->add('storefronts', [
            'directory_show_items' => fn (Blueprint $t) => $t->boolean('directory_show_items')->default(true),
            // Null until the owner has been told (or chose it), so nothing appears without notice.
            'directory_items_from' => fn (Blueprint $t) => $t->timestamp('directory_items_from')->nullable(),
            'banner_thumb'         => fn (Blueprint $t) => $t->string('banner_thumb')->nullable(),
        ]);

        foreach (['storefront_products', 'storefront_services'] as $table) {
            $this->add($table, [
                // null = fine, held = waiting for a check, hidden = removed by us, cleared = checked and allowed
                'directory_hold'        => fn (Blueprint $t) => $t->string('directory_hold', 20)->nullable()->index(),
                'directory_hold_reason' => fn (Blueprint $t) => $t->string('directory_hold_reason', 255)->nullable(),
            ]);
        }

        foreach (['storefront_product_images', 'storefront_service_images'] as $table) {
            $this->add($table, ['thumb_path' => fn (Blueprint $t) => $t->string('thumb_path')->nullable()]);
        }

        $this->add('directory_reports', [
            'item_type' => fn (Blueprint $t) => $t->string('item_type', 20)->nullable(),
            'item_id'   => fn (Blueprint $t) => $t->unsignedBigInteger('item_id')->nullable(),
        ]);
    }

    public function down(): void
    {
        // Left as a no-op: dropping columns cannot be rolled back safely on MariaDB.
    }

    /** @param array<string,\Closure> $columns */
    private function add(string $table, array $columns): void
    {
        foreach ($columns as $name => $define) {
            if (! Schema::hasColumn($table, $name)) {
                Schema::table($table, fn (Blueprint $t) => $define($t));
            }
        }
    }
};
