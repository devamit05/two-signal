<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Assumes this table may already exist in production.
     * Creates it only when missing so local/dev still works.
     */
    public function up(): void
    {
        if (Schema::hasTable('app_users')) {
            return;
        }

        Schema::create('app_users', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('user_id')->unique();
            $table->string('onesignal_id')->nullable()->index();
            $table->string('revenuecat_id')->nullable()->index();
            $table->json('collection')->nullable();
            $table->json('wishlist')->nullable();
            $table->string('favourite_theme')->nullable()->index();
            $table->boolean('is_subscriber')->default(false)->index();
            $table->timestamp('first_seen')->nullable()->index();
            $table->timestamp('last_seen')->nullable()->index();
            $table->string('platform')->nullable()->index(); // ios | android
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_users');
    }
};
