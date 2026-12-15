<?php

return [
    'app_id' => env('ONESIGNAL_APP_ID'),
    'rest_api_key' => env('ONESIGNAL_REST_API_KEY'),
    'api_url' => env('ONESIGNAL_API_URL', 'https://onesignal.com/api/v1'),
    // User Model API (View user / subscriptions) lives on api.onesignal.com
    'users_api_url' => env('ONESIGNAL_USERS_API_URL', 'https://api.onesignal.com'),

    /*
    |--------------------------------------------------------------------------
    | Plan (for Management rate-limit display)
    |--------------------------------------------------------------------------
    |
    | OneSignal does not expose plan/quota via the REST API. Set this to match
    | your OneSignal billing plan so Management can show the correct ceilings.
    | Values: free | paid
    |
    */
    'plan' => env('ONESIGNAL_PLAN', 'paid'),

    /*
    | Documented OneSignal API ceilings (requests/sec/app). See:
    | https://documentation.onesignal.com/reference/rate-limits
    */
    'rate_limits' => [
        'create_or_cancel_message' => [
            'free' => 150,
            'paid' => 6000,
            'unit' => 'requests/sec/app',
            'label' => 'Create / cancel message',
            'notes' => 'POST and DELETE /notifications share this bucket.',
        ],
        'users_or_subscriptions' => [
            'free' => 1000,
            'paid' => 1000,
            'unit' => 'requests/sec/app',
            'label' => 'Create / update / delete users or subscriptions',
            'notes' => 'Also 1 req/sec per user or subscription; up to 100 property updates per request.',
        ],
        'view_endpoints' => [
            'free' => 1,
            'paid' => 1,
            'unit' => 'requests/sec/app',
            'label' => 'View endpoints (messages, templates, users)',
            'notes' => 'Up to 10 look-back requests/sec.',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | OneSignal Data Feeds (dashboard-configured, resolved at send time)
    |--------------------------------------------------------------------------
    |
    | Feeds are created in OneSignal (Data → Data Feeds). Alias is what you
    | reference in Liquid: {{ data_feed.rewards.points }}
    |
    | Attach the feed on the OneSignal template (Personalization → Data Feeds)
    | when sending via template_id. Liquid in title/body is passed through as-is.
    |
    */
    'data_feeds' => [
        [
            'name' => env('ONESIGNAL_DATA_FEED_REWARDS_NAME', 'Rewards'),
            'alias' => env('ONESIGNAL_DATA_FEED_REWARDS_ALIAS', 'rewards'),
            'method' => env('ONESIGNAL_DATA_FEED_REWARDS_METHOD', 'POST'),
            'url' => env('ONESIGNAL_DATA_FEED_REWARDS_URL'),
            'body' => [
                'external_id' => '{{ subscription.external_id }}',
                'firebase_uid' => '{{ subscription.external_id }}',
            ],
            'fields' => [
                ['key' => 'points', 'label' => 'Credits'],
                ['key' => 'userid', 'label' => 'User ID'],
                ['key' => 'max_redeemable', 'label' => 'Max redeemable'],
                ['key' => 'min_redeemable', 'label' => 'Min redeemable'],
                ['key' => 'last_updated', 'label' => 'Last updated'],
            ],
            'notes' => 'Fetched directly from BrickSearch stud-points (not OneSignal Data Feeds). Lookup id: tags.firebase_uid → revenuecat_id → user_id.',
        ],
    ],

    'bricksearch' => [
        'api_base' => env('BRICKSEARCH_API_BASE', 'https://api.bricksearch.app'),
        'api_key' => env('BRICKSEARCH_API_KEY'),
    ],
];
