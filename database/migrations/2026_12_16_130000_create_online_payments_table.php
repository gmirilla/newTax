<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // MySQL and MariaDB cannot roll back schema changes, so a failed run can
        // leave this table half built. Clear it, but never if it holds data.
        if (Schema::hasTable('online_payments') && DB::table('online_payments')->doesntExist()) {
            Schema::drop('online_payments');
        }

        Schema::create('online_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->foreignId('gateway_id')->nullable()->constrained('tenant_payment_gateways')->nullOnDelete();
            $table->string('provider', 30);
            $table->string('mode', 4);
            $table->string('reference', 60)->unique();
            $table->decimal('amount', 15, 2);
            $table->string('currency', 3)->default('NGN');
            $table->string('payer_email');
            // pending | paid | failed | review | test_successful
            $table->string('status', 20)->default('pending')->index();
            $table->string('review_reason')->nullable();
            $table->foreignId('invoice_payment_id')->nullable()->constrained('invoice_payments')->nullOnDelete();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->foreignId('resolved_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['invoice_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('online_payments');
    }
};
