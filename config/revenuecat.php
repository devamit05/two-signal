<?php

return [

    'project_id' => env('REVENUECAT_PROJECT_ID'),

    'api_key' => env('REVENUECAT_API_KEY'),

    'api_base' => env('REVENUECAT_API_BASE', 'https://api.revenuecat.com/v2'),

    'enabled' => filled(env('REVENUECAT_PROJECT_ID')) && filled(env('REVENUECAT_API_KEY')),

    'webhook_auth' => env('REVENUECAT_WEBHOOK_AUTH'),

    'annual_product_ids' => env('REVENUECAT_ANNUAL_PRODUCT_IDS', ''),

];
