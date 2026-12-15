<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('message_templates')) {
            return;
        }

        if (Schema::hasColumn('message_templates', 'youtube_url')) {
            return;
        }

        Schema::table('message_templates', function (Blueprint $table) {
            $table->string('youtube_url', 2048)->nullable()->after('url');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('message_templates') || ! Schema::hasColumn('message_templates', 'youtube_url')) {
            return;
        }

        Schema::table('message_templates', function (Blueprint $table) {
            $table->dropColumn('youtube_url');
        });
    }
};
