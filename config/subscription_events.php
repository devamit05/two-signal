<?php

return [

    'endpoint' => env('SUBSCRIPTION_EVENTS_ENDPOINT'),

    'secret' => env('SUBSCRIPTION_EVENTS_SECRET'),

    'enabled' => filled(env('SUBSCRIPTION_EVENTS_ENDPOINT')) && filled(env('SUBSCRIPTION_EVENTS_SECRET')),

    'ending_soon_days' => (int) env('SUBSCRIPTION_EVENTS_ENDING_SOON_DAYS', 5),

    'retention_months' => (int) env('SUBSCRIPTION_RETENTION_MONTHS', 12),

    'streak_gap_days' => (int) env('SUBSCRIPTION_STREAK_GAP_DAYS', 3),

    'max_attempts' => (int) env('SUBSCRIPTION_EVENTS_MAX_ATTEMPTS', 30),

    'timeout' => (int) env('SUBSCRIPTION_EVENTS_TIMEOUT', 10),

    'include_sandbox' => filter_var(env('SUBSCRIPTION_EVENTS_INCLUDE_SANDBOX', false), FILTER_VALIDATE_BOOLEAN),

    'reconcile_stale_days' => (int) env('SUBSCRIPTION_RECONCILE_STALE_DAYS', 7),

];
