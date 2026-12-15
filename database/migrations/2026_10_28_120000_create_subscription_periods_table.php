<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('subscription_periods')) {
            return;
        }

        Schema::create('subscription_periods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('app_user_id')->constrained('app_users')->cascadeOnDelete();
            $table->string('revenuecat_customer_id')->index();
            $table->string('rc_subscription_id')->nullable()->index();
            $table->string('store_transaction_id');
            $table->string('product_id');
            $table->string('plan_type', 16);
            $table->string('period_type', 16);
            $table->timestamp('starts_at');
            $table->timestamp('ends_at')->nullable();
            $table->unsignedSmallInteger('paid_months')->default(0);
            $table->timestamp('refunded_at')->nullable();
            $table->string('source', 32);
            $table->string('environment', 32)->nullable();
            $table->timestamps();

            $table->unique(
                ['revenuecat_customer_id', 'store_transaction_id'],
                'subscription_periods_customer_txn_unique'
            );
            $table->unique(
                ['revenuecat_customer_id', 'product_id', 'starts_at'],
                'subscription_periods_customer_product_start_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_periods');
    }
};
