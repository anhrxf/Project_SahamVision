<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'twelvedata' => [
        'key' => env('TWELVEDATA_API_KEY'),
        'base_url' => env('TWELVEDATA_BASE_URL', 'https://api.twelvedata.com'),
        'credits_per_minute' => (int) env('TWELVEDATA_CREDITS_PER_MINUTE', 8),
    ],

    'bybit' => [
        'key' => env('BYBIT_API_KEY'),
        'secret' => env('BYBIT_API_SECRET'),
        'base_url' => env('BYBIT_BASE_URL', 'https://api.bybit.com'),
    ],

    'goapi' => [
        'key' => env('GOAPI_KEY'),
        'base_url' => env('GOAPI_BASE_URL', 'https://api.goapi.io/stock/idx'),
        'timeout' => (int) env('GOAPI_TIMEOUT', 10),
    ],

];
