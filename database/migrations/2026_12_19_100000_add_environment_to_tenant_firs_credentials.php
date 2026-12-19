<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Re-runnable: MariaDB cannot roll back a half-applied schema change.
        if (! Schema::hasColumn('tenant_firs_credentials', 'environment')) {
            Schema::table('tenant_firs_credentials', function (Blueprint $table) {
                // null = legacy row, keeps using the platform-wide FIRS_BASE_URL.
                $table->string('environment', 20)->nullable()->after('is_active');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('tenant_firs_credentials', 'environment')) {
            Schema::table('tenant_firs_credentials', function (Blueprint $table) {
                $table->dropColumn('environment');
            });
        }
    }
};
