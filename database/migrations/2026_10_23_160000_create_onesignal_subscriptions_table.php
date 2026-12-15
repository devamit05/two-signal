<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('onesignal_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->string('onesignal_player_id', 64)->unique();
            $table->string('external_user_id', 128)->nullable()->index();
            $table->json('tags');
            $table->string('display_name')->nullable();
            $table->dateTime('subscription_created_at')->nullable()->index();
            $table->timestamp('first_synced_at')->useCurrent();
            $table->timestamp('last_synced_at')->useCurrent();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('onesignal_subscriptions');
    }
};
