<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('local_audiences') && ! Schema::hasTable('segments')) {
            Schema::rename('local_audiences', 'segments');
        }

        if (! Schema::hasTable('segments')) {
            throw new \RuntimeException('Cannot create audience_members because the segments table does not exist.');
        }

        if (! Schema::hasTable('audience_members')) {
            Schema::create('audience_members', function (Blueprint $table) {
                $table->id();
                $table->foreignId('local_audience_id')->constrained('segments')->cascadeOnDelete();
                $table->string('firebase_uid')->nullable()->index();
                $table->string('onesignal_player_id')->nullable()->index();
                $table->string('revenuecat_id')->nullable()->index();
                $table->string('display_name')->nullable();
                $table->string('currency', 8)->nullable();
                $table->string('product_id')->nullable();
                $table->json('tags')->nullable();
                $table->timestamps();
            });

            return;
        }

        Schema::table('audience_members', function (Blueprint $table) {
            if (! Schema::hasColumn('audience_members', 'local_audience_id')) {
                $table->foreignId('local_audience_id')->after('id')->constrained('segments')->cascadeOnDelete();
            }
        });

        $hasForeignKey = collect(Schema::getForeignKeys('audience_members'))
            ->contains(fn (array $key) => ($key['name'] ?? '') === 'audience_members_local_audience_id_foreign');

        if (! $hasForeignKey && Schema::hasColumn('audience_members', 'local_audience_id')) {
            Schema::table('audience_members', function (Blueprint $table) {
                $table->foreign('local_audience_id', 'audience_members_local_audience_id_foreign')
                    ->references('id')
                    ->on('segments')
                    ->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('audience_members');
    }
};
