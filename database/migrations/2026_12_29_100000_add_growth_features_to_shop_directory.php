<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Shop Directory: daily totals, ranking, automatic re-approval, customer reviews and paid placement. */
return new class extends Migration
{
    /** Re-runnable: MariaDB cannot roll back a half-applied schema change. */
    public function up(): void
    {
        $this->add('storefronts', [
            // 0 low, 1 normal, 2 high. Set nightly by directory:refresh-ranking.
            'directory_rank'             => fn (Blueprint $t) => $t->unsignedTinyInteger('directory_rank')->default(1),
            // Set when an edit went live without a person looking; cleared once one has.
            'directory_auto_approved_at' => fn (Blueprint $t) => $t->timestamp('directory_auto_approved_at')->nullable()->index(),
            'directory_show_reviews'     => fn (Blueprint $t) => $t->boolean('directory_show_reviews')->default(false),
        ]);
        $this->add('storefront_orders', [
            'review_asked_at' => fn (Blueprint $t) => $t->timestamp('review_asked_at')->nullable(),
        ]);

        // Totals only: nothing here can identify a visitor.
        $this->create('directory_stats', function (Blueprint $t) {
            $t->id();
            $t->foreignId('storefront_id')->constrained()->cascadeOnDelete();
            $t->date('day');
            foreach (['views', 'looks', 'visits', 'whatsapp'] as $column) {
                $t->unsignedInteger($column)->default(0);
            }
            $t->unique(['storefront_id', 'day']);
            $t->index('day');
        });

        $this->create('directory_reviews', function (Blueprint $t) {
            $t->id();
            $t->foreignId('storefront_id')->constrained()->cascadeOnDelete();
            $t->foreignId('storefront_order_id')->unique()->constrained()->cascadeOnDelete();
            $t->string('customer_hash', 64);
            $t->string('author', 60);
            $t->unsignedTinyInteger('rating');
            $t->text('body')->nullable();
            $t->string('status', 20)->default('pending'); // pending, published, hidden
            $t->string('hidden_reason', 255)->nullable();
            $t->timestamp('published_at')->nullable();
            $t->text('reply')->nullable();
            $t->timestamp('replied_at')->nullable();
            $t->timestamps();
            $t->unique(['storefront_id', 'customer_hash']); // one review per customer per shop
            $t->index(['storefront_id', 'status']);
            $t->index('status');
        });

        $this->create('directory_features', function (Blueprint $t) {
            $t->id();
            $t->foreignId('storefront_id')->constrained()->cascadeOnDelete();
            $t->string('reference', 60)->nullable()->unique(); // null when given by us
            $t->decimal('amount', 12, 2)->default(0);
            $t->unsignedSmallInteger('days');
            $t->string('status', 20); // pending, paid, granted, mismatch
            $t->timestamp('paid_at')->nullable();
            $t->timestamp('starts_at')->nullable();
            $t->timestamp('ends_at')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['status', 'ends_at']);
        });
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

    private function create(string $table, \Closure $define): void
    {
        if (! Schema::hasTable($table)) {
            Schema::create($table, $define);
        }
    }
};
