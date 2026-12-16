<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_payment_gateways', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 30);
            $table->string('mode', 4); // test | live
            $table->text('credentials'); // encrypted
            $table->string('secret_last4', 4);
            $table->foreignId('account_id')->nullable()->constrained('accounts')->nullOnDelete();
            $table->boolean('is_active')->default(false);
            $table->timestamp('verified_at')->nullable();
            $table->string('webhook_token', 64)->unique();
            $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['tenant_id', 'provider', 'mode']);
        });

        // At most one active gateway per company, enforced by the database.
        DB::statement('CREATE UNIQUE INDEX tenant_payment_gateways_one_active ON tenant_payment_gateways (tenant_id) WHERE is_active');

        // Turn the feature on for paid plans.
        foreach (DB::table('plans')->where('price_monthly', '>', 0)->get(['id', 'limits']) as $plan) {
            $limits = json_decode($plan->limits ?? '[]', true) ?: [];
            $limits['online_payments'] = true;

            DB::table('plans')->where('id', $plan->id)->update(['limits' => json_encode($limits)]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_payment_gateways');
    }
};
