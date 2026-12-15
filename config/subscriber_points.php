<?php

return [
    /*
    | When BrickSearch credits subscriber points it inserts a row into
    | points_credit_events with notify_pending = true. This desk checks
    | that cell daily and sends the balance tag update + deposit push.
    */
    'dispatch_hour' => (int) env('SUBSCRIBER_POINTS_DISPATCH_HOUR', 9),

    // Noon in this zone. App timezone may stay UTC.
    'sync_timezone' => env('CREDIT_TRANSACTIONS_TIMEZONE', 'Europe/London'),
    'monthly_credits' => 50,

    'push' => [
        'heading' => '{points} Brick Points added',
        'body' => 'Thanks for being a Brick Search subscriber. Another {points} points have just landed in your account.',
        'url' => env('SUBSCRIBER_POINTS_PUSH_URL'),
    ],
];
