<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('points_credit_events')) {
            return;
        }

        Schema::create('points_credit_events', function (Blueprint $table) {
            $table->id();
            $table->string('user_id')->index();
            $table->unsignedInteger('points_added');
            $table->unsignedInteger('balance_after')->nullable();
            $table->string('reason')->default('subscriber_reward')->index();
            $table->boolean('notify_pending')->default(true)->index();
            $table->timestamp('balance_synced_at')->nullable();
            $table->timestamp('push_sent_at')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->string('onesignal_notification_id')->nullable();
            $table->foreignId('campaign_id')->nullable()->constrained('notification_campaigns')->nullOnDelete();
            $table->json('meta')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('points_credit_events');
    }
};
