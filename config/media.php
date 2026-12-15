<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Media library storage
    |--------------------------------------------------------------------------
    |
    | Files are served to email clients and push devices, so the disk must be
    | publicly reachable over https. The "public" disk needs
    | `php artisan storage:link` and a real APP_URL; point MEDIA_DISK at "s3"
    | (or any other public disk) to host them elsewhere.
    |
    */

    'disk' => env('MEDIA_DISK', 'public'),

    'directory' => 'media',

    // Per-file upload limit in kilobytes.
    'max_kb' => (int) env('MEDIA_MAX_KB', 5120),

    'mimes' => ['jpg', 'jpeg', 'png', 'gif', 'webp'],

];
