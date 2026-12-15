<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('revenuecat_webhook_events')) {
            return;
        }

        Schema::create('revenuecat_webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('rc_event_id', 191)->unique();
            $table->string('type')->index();
            $table->string('app_user_id_raw')->nullable()->index();
            $table->timestamp('event_timestamp')->nullable();
            $table->json('payload');
            $table->timestamp('processed_at')->nullable()->index();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('revenuecat_webhook_events');
    }
};
