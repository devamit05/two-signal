<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! config('supabase.enabled')) {
            return;
        }

        $connection = (string) config('supabase.connection', 'supabase');
        $schema = Schema::connection($connection);

        if (! $schema->hasTable('message_templates')) {
            $schema->create('message_templates', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('channel');
                $table->string('subject')->nullable();
                $table->string('heading')->nullable();
                $table->text('body');
                $table->string('url')->nullable();
                $table->string('image_url', 2048)->nullable();
                $table->string('youtube_url', 2048)->nullable();
                $table->timestamps();
            });
        }

        foreach (['image_url', 'youtube_url'] as $column) {
            if (! $schema->hasColumn('message_templates', $column)) {
                $schema->table('message_templates', function (Blueprint $table) use ($column) {
                    $table->string($column, 2048)->nullable();
                });
            }
        }
    }

    public function down(): void
    {
        if (! config('supabase.enabled')) {
            return;
        }

        Schema::connection((string) config('supabase.connection', 'supabase'))
            ->dropIfExists('message_templates');
    }
};
