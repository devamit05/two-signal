<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('subscriber_subscriptions')) {
            return;
        }

        Schema::create('subscriber_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('app_user_id')->unique()->constrained('app_users')->cascadeOnDelete();
            $table->string('user_id')->index();
            $table->string('revenuecat_customer_id')->nullable()->index();
            $table->string('plan_type', 16)->nullable();
            $table->string('product_id')->nullable();
            $table->string('store')->nullable();
            $table->string('status', 32)->nullable()->index();
            $table->boolean('will_renew')->default(false);
            $table->boolean('is_trial')->default(false);
            $table->timestamp('original_start_at')->nullable();
            $table->timestamp('current_period_start_at')->nullable();
            $table->timestamp('current_period_end_at')->nullable()->index();
            $table->unsignedInteger('total_paid_months')->nullable();
            $table->unsignedInteger('consecutive_months')->nullable();
            $table->unsignedInteger('subscription_length_months')->nullable();
            $table->timestamp('current_streak_started_at')->nullable();
            $table->timestamp('expired_at')->nullable()->index();
            $table->string('last_event_type')->nullable();
            $table->string('last_event_id')->nullable();
            $table->timestamp('last_event_at')->nullable();
            $table->boolean('needs_reconciliation')->default(false)->index();
            $table->string('reconciliation_reason')->nullable();
            $table->string('history_source', 32)->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->string('environment', 32)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscriber_subscriptions');
    }
};
