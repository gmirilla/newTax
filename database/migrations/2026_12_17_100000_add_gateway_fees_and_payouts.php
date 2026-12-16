<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // MySQL and MariaDB cannot roll back schema changes, so every step here
        // must be safe to run again after a failure.
        if (Schema::hasTable('gateway_payouts')
            && !Schema::hasColumn('online_payments', 'payout_id')
            && DB::table('gateway_payouts')->doesntExist()) {
            Schema::drop('gateway_payouts'); // possibly half built
        }

        if (!Schema::hasTable('gateway_payouts')) {
            Schema::create('gateway_payouts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
                $table->foreignId('bank_account_id')->constrained('accounts'); // the ledger account
                $table->date('payout_date');
                $table->decimal('gross', 15, 2);
                $table->decimal('fees', 15, 2);
                $table->decimal('net', 15, 2);
                $table->string('note')->nullable();
                $table->foreignId('transaction_id')->nullable()->constrained('transactions')->nullOnDelete();
                $table->foreignId('reversal_transaction_id')->nullable()->constrained('transactions')->nullOnDelete();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('voided_at')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasColumn('online_payments', 'fee')) {
            Schema::table('online_payments', function (Blueprint $table) {
                $table->decimal('fee', 15, 2)->nullable(); // null = not yet known
            });
        }

        if (!Schema::hasColumn('online_payments', 'fee_transaction_id')) {
            Schema::table('online_payments', function (Blueprint $table) {
                $table->foreignId('fee_transaction_id')->nullable()->constrained('transactions')->nullOnDelete();
            });
        }

        if (!Schema::hasColumn('online_payments', 'payout_id')) {
            Schema::table('online_payments', function (Blueprint $table) {
                $table->foreignId('payout_id')->nullable()->constrained('gateway_payouts')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::table('online_payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('payout_id');
            $table->dropConstrainedForeignId('fee_transaction_id');
            $table->dropColumn('fee');
        });

        Schema::dropIfExists('gateway_payouts');
    }
};
