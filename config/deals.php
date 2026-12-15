<?php

return [
    /*
    | API key for GET /api/deals/events* (header X-Api-Key or Bearer).
    */
    'api_key' => env('DEALS_API_KEY'),

    /*
    | When deals:fetch upserts a row, emit deal_events for price/discount changes.
    */
    'events' => [
        'min_discount' => (int) env('DEALS_EVENT_MIN_DISCOUNT', 1),
        'track_first_seen_sales' => (bool) env('DEALS_EVENT_TRACK_FIRST_SEEN', true),
        'track_price_only_changes' => (bool) env('DEALS_EVENT_TRACK_PRICE_ONLY', true),
    ],

    'retailers' => [
        'zavvi' => [
            'api_id' => 1,
            'name' => 'Zavvi UK',
            'slug' => 'zavvi',
        ],
        'john-lewis' => [
            'api_id' => 2,
            'name' => 'John Lewis & Partners',
            'slug' => 'john-lewis',
        ],
        'lego' => [
            'api_id' => 3,
            'name' => 'LEGO UK',
            'slug' => 'lego',
        ],
        'lego-us' => [
            'api_id' => 13,
            'name' => 'LEGO USA',
            'slug' => 'lego-us',
        ],
    ],

    'lego' => [
        'feed_url' => env('LEGO_FEED_URL', 'https://www.lego.com/lego_feed_en-GB.txt'),
        'affiliate_prefix' => env(
            'LEGO_AFFILIATE_PREFIX',
            'https://click.linksynergy.com/deeplink?id=US9P/9RI/vA&mid=24340&murl=https://www.lego.com/en-gb/product/'
        ),
        'merchant_name' => 'LEGO SYSTEM A/S',
        'require_discount' => (bool) env('LEGO_REQUIRE_DISCOUNT', true),
    ],

    'lego_us' => [
        'feed_url' => env('LEGO_US_FEED_URL', 'https://www.lego.com/lego_feed_en-US.txt'),
        'affiliate_prefix' => env(
            'LEGO_US_AFFILIATE_PREFIX',
            'https://click.linksynergy.com/deeplink?id=US9P/9RI/vA&mid=13923&murl=https://www.lego.com/en-us/product/'
        ),
        'merchant_name' => 'LEGO SYSTEM A/S US',
        'require_discount' => (bool) env('LEGO_US_REQUIRE_DISCOUNT', true),
    ],

    'john_lewis' => [
        'account_sid' => env('IMPACT_ACCOUNT_SID'),
        'auth_token' => env('IMPACT_AUTH_TOKEN'),
        'catalog_id' => env('IMPACT_CATALOG_ID', '11415'),
        'page_size' => (int) env('IMPACT_PAGE_SIZE', 10000),
    ],

    'zavvi' => [
        'api_key' => env('AWIN_API_KEY'),
        'feed_id' => env('AWIN_FEED_ID', '2549'),
        'brand_ids' => env('AWIN_BRAND_IDS', '63377,66545,72735,79947,79949,79955,83123,83963,83965,83971'),
        'awin_mid' => env('AWIN_MID', '2549'),
        'affiliate_id' => env('AWIN_AFFILIATE_ID', '212739'),
        'click_ref' => env('AWIN_CLICK_REF', 'Twosignal'),
    ],
];
