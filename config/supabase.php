<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Twosignal audience store (Supabase Postgres)
    |--------------------------------------------------------------------------
    |
    | Saved segments and OneSignal name-list members live here so the central
    | MySQL app_users table is not modified on refresh.
    |
    */

    'connection' => env('SUPABASE_DB_CONNECTION', 'supabase'),

    'enabled' => filter_var(env('SUPABASE_ENABLED', false), FILTER_VALIDATE_BOOL),

];
