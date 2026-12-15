<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('push_deliveries')) {
            return;
        }

        Schema::create('push_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('push_device_id')->constrained('push_devices');
            $table->unsignedBigInteger('notification_campaign_id')->nullable();
            $table->string('status', 32); // accepted | failed | invalid_token
            $table->string('fcm_message_id')->nullable();
            $table->string('error_code', 64)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->timestamp('clicked_at')->nullable();
            $table->timestamps();

            $table->unique(
                ['notification_campaign_id', 'push_device_id'],
                'push_deliveries_campaign_device_unique'
            );
            $table->foreign('notification_campaign_id', 'push_deliveries_campaign_id_foreign')
                ->references('id')
                ->on('notification_campaigns')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('push_deliveries');
    }
};
