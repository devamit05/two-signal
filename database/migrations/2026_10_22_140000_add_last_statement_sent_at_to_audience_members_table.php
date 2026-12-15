<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach ($this->connections() as $connection) {
            if (! Schema::connection($connection)->hasTable('audience_members')) {
                continue;
            }
            if (Schema::connection($connection)->hasColumn('audience_members', 'last_statement_sent_at')) {
                continue;
            }

            Schema::connection($connection)->table('audience_members', function (Blueprint $table) {
                $table->timestampTz('last_statement_sent_at')->nullable()->after('product_id');
            });
        }
    }

    public function down(): void
    {
        foreach ($this->connections() as $connection) {
            if (! Schema::connection($connection)->hasTable('audience_members')) {
                continue;
            }
            if (! Schema::connection($connection)->hasColumn('audience_members', 'last_statement_sent_at')) {
                continue;
            }

            Schema::connection($connection)->table('audience_members', function (Blueprint $table) {
                $table->dropColumn('last_statement_sent_at');
            });
        }
    }

    /**
     * @return list<string>
     */
    private function connections(): array
    {
        $names = [(string) config('database.default')];
        if (config('supabase.enabled')) {
            $names[] = (string) config('supabase.connection', 'supabase');
        }

        return array_values(array_unique(array_filter($names)));
    }
};
