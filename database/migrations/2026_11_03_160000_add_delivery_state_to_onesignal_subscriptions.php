<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('onesignal_subscriptions', function (Blueprint $table) {
            $table->boolean('invalid_identifier')->nullable()->after('display_name');
            $table->integer('notification_types')->nullable()->after('invalid_identifier');
            $table->unsignedSmallInteger('device_type')->nullable()->after('notification_types');
        });
    }

    public function down(): void
    {
        Schema::table('onesignal_subscriptions', function (Blueprint $table) {
            $table->dropColumn(['invalid_identifier', 'notification_types', 'device_type']);
        });
    }
};
