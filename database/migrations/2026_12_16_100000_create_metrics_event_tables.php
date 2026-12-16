<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Dated history of subscription changes; the tenants table only holds the current state.
        Schema::create('subscription_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('event', 30); // trial_started | trial_ended | cancelled | suspended | downgraded
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30)->nullable();
            $table->unsignedBigInteger('from_plan_id')->nullable();
            $table->unsignedBigInteger('to_plan_id')->nullable();
            $table->timestamp('occurred_at');

            $table->index(['event', 'occurred_at']);
        });

        // Server exceptions, grouped by where they happen into 10-minute buckets. No request data.
        Schema::create('error_events', function (Blueprint $table) {
            $table->id();
            $table->string('fingerprint', 40);
            $table->timestamp('bucket_at');
            $table->string('exception_class');
            $table->string('location');
            $table->string('message', 300)->nullable();
            $table->unsignedInteger('occurrences')->default(1);

            $table->unique(['fingerprint', 'bucket_at']);
            $table->index('bucket_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('error_events');
        Schema::dropIfExists('subscription_events');
    }
};
