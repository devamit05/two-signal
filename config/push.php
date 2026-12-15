<?php

return [
    /*
    | Driver for desk-originated push.
    | onesignal keeps the current sender. fcm uses Firebase HTTP v1.
    | Rollback is switching this back to onesignal.
    */
    'driver' => env('PUSH_DRIVER', 'onesignal'),

    'firebase' => [
        'project_id' => env('FIREBASE_PROJECT_ID'),
        'credentials' => env('FIREBASE_CREDENTIALS'),
    ],

    'ttl_seconds' => (int) env('FCM_TTL_SECONDS', 86400),
];
