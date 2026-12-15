<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('local_audiences') && ! Schema::hasTable('segments')) {
            Schema::rename('local_audiences', 'segments');
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('segments') && ! Schema::hasTable('local_audiences')) {
            Schema::rename('segments', 'local_audiences');
        }
    }
};
