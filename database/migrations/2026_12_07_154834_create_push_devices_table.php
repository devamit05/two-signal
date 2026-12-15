<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('push_devices')) {
            return;
        }

        Schema::create('push_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('app_user_id')->nullable()->constrained('app_users')->nullOnDelete();
            $table->string('revenuecat_id')->index();
            $table->string('firebase_uid', 128)->nullable()->index();
            $table->string('platform', 16); // ios | android
            $table->string('token', 512)->unique();
            $table->string('app_version', 32)->nullable();
            $table->string('locale', 35)->nullable();
            $table->string('permission_status', 32); // authorized | denied | provisional | not_determined
            $table->timestamp('last_seen_at')->nullable()->index();
            $table->timestamp('disabled_at')->nullable();
            $table->string('disabled_reason', 64)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('push_devices');
    }
};
