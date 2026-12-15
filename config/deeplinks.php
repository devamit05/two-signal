<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Brick Search app deeplinks
    |--------------------------------------------------------------------------
    |
    | Used in email templates. Example: bricksearchapp://bricksearch.app/72037
    |
    */

    'scheme' => env('DEEPLINK_SCHEME', 'bricksearchapp'),

    'prefix' => env('DEEPLINK_PREFIX', 'bricksearchapp://bricksearch.app/'),

];
