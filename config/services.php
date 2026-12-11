<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    */
    'postmark' => ['key' => env('POSTMARK_API_KEY')],
    'resend' => ['key' => env('RESEND_API_KEY')],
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
    'xibo' => [
        'base_url' => env('XIBO_BASE_URL', 'http://localhost:8081'),
        'client_id' => env('XIBO_CLIENT_ID'),
        'client_secret' => env('XIBO_CLIENT_SECRET'),
        'timeout' => (int) env('XIBO_TIMEOUT', 30),
        'image_duration' => (int) env('XIBO_IMAGE_DURATION_SECONDS', 10),
    ],
];
