<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Re-runnable: MariaDB cannot roll back a half-applied schema change. */
    public function up(): void
    {
        if (! Schema::hasColumn('storefront_services', 'price_on_request')) {
            Schema::table('storefront_services', function (Blueprint $table) {
                $table->boolean('price_on_request')->default(false);
            });
        }
    }

    public function down(): void
    {
        // Left as a no-op: dropping a column cannot be rolled back safely on MariaDB.
    }
};
