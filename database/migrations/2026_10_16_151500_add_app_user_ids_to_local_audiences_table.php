<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('segments') || Schema::hasColumn('segments', 'app_user_ids')) {
            return;
        }

        Schema::table('segments', function (Blueprint $table) {
            $table->json('app_user_ids')->nullable();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('segments') || ! Schema::hasColumn('segments', 'app_user_ids')) {
            return;
        }

        Schema::table('segments', function (Blueprint $table) {
            $table->dropColumn('app_user_ids');
        });
    }
};
