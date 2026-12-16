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
        if (Schema::hasTable('tenant_payment_gateways') && DB::table('tenant_payment_gateways')->doesntExist()) {
            Schema::drop('tenant_payment_gateways');
        }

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
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            // No partial indexes here: index a column that is NULL unless active.
            Schema::table('tenant_payment_gateways', function (Blueprint $table) {
                $table->unsignedBigInteger('active_tenant_id')->nullable()
                    ->virtualAs('if(is_active, tenant_id, null)')
                    ->unique('tenant_payment_gateways_one_active');
            });
        } else {
            DB::statement('CREATE UNIQUE INDEX tenant_payment_gateways_one_active ON tenant_payment_gateways (tenant_id) WHERE is_active');
        }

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
