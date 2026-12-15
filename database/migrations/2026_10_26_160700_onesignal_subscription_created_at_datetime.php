<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('onesignal_subscriptions')) {
            return;
        }

        if (Schema::getConnection()->getDriverName() !== 'mysql') {
            return;
        }

        // TIMESTAMP applies session TZ/DST; OneSignal export times are UTC wall clock.
        DB::statement('ALTER TABLE onesignal_subscriptions MODIFY subscription_created_at DATETIME NULL');
    }

    public function down(): void
    {
        if (! Schema::hasTable('onesignal_subscriptions')) {
            return;
        }

        if (Schema::getConnection()->getDriverName() !== 'mysql') {
            return;
        }

        DB::statement('ALTER TABLE onesignal_subscriptions MODIFY subscription_created_at TIMESTAMP NULL');
    }
};
