<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class SupabaseAudiences
{
    public static function enabled(): bool
    {
        if (! filter_var(config('supabase.enabled'), FILTER_VALIDATE_BOOL)) {
            return false;
        }

        return static::supabaseConnectionUsable();
    }

    public static function connection(): string
    {
        return (string) config('supabase.connection', 'supabase');
    }

    /**
     * Connection used for segments / audience_members (MySQL when Supabase is off or unreachable).
     */
    public static function storageConnection(): string
    {
        return static::enabled()
            ? static::connection()
            : (string) config('database.default');
    }

    public static function audiencesTableReady(): bool
    {
        return static::hasTable('segments');
    }

    public static function membersTableReady(): bool
    {
        return static::hasTable('audience_members');
    }

    private static function hasTable(string $table): bool
    {
        try {
            return Schema::connection(static::storageConnection())->hasTable($table);
        } catch (Throwable) {
            return false;
        }
    }

    private static function supabaseConnectionUsable(): bool
    {
        static $usable = null;
        if ($usable !== null) {
            return $usable;
        }

        try {
            DB::connection(static::connection())->getPdo();
            $usable = true;
        } catch (Throwable) {
            $usable = false;
        }

        return $usable;
    }
}
